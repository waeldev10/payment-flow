<?php

namespace App\Services\Payments;

use App\Data\Payments\WebhookResult;
use App\Enums\PaymentAttemptStatus;
use App\Enums\WebhookEventStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\PaymentGateway;
use App\Models\Refund;
use App\Models\WebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessStripeWebhookService
{
    public function __construct(
        private readonly PaymentLifecycleService $lifecycle,
        private readonly PaymentNotificationService $notifications,
        private readonly PaymentStateValidator $validator,
        private readonly PaymentIntentReferenceService $paymentIntentReferences,
    ) {}

    public function handle(PaymentGateway $gateway, WebhookResult $result): WebhookEvent
    {
        try {
            $event = WebhookEvent::query()->create([
                'gateway_id' => $gateway->getKey(),
                'event_id' => $result->eventId,
                'event_type' => $result->eventType,
                'payload' => $result->toArray(),
                'status' => WebhookEventStatus::Pending,
            ]);
        } catch (UniqueConstraintViolationException) {
            $event = WebhookEvent::withTrashed()
                ->where('gateway_id', $gateway->getKey())
                ->where('event_id', $result->eventId)
                ->firstOrFail();
            Log::info('Duplicate Stripe webhook delivery reused the existing event.', [
                'gateway_code' => $gateway->code,
                'event_id' => $result->eventId,
                'event_status' => $event->status->value,
            ]);
        }

        try {
            $processed = DB::transaction(function () use ($event, $result, $gateway): array {
                $event = WebhookEvent::withTrashed()->whereKey($event->getKey())->lockForUpdate()->firstOrFail();

                if ($event->status === WebhookEventStatus::Ignored
                    && $event->payment_attempt_id === null
                    && $event->refund_id === null
                    && $result->paymentStatus === null
                    && $result->refundReference === null) {
                    $attempt = $this->findAttempt($gateway, $result);

                    if ($attempt !== null && $this->eventMatchesAttempt($result, $attempt)) {
                        $event->forceFill(['payment_attempt_id' => $attempt->getKey()])->save();
                    }
                }

                if (in_array($event->status, [WebhookEventStatus::Processed, WebhookEventStatus::Ignored], true)) {
                    return ['event' => $event, 'notification' => null];
                }

                $event->forceFill([
                    'status' => WebhookEventStatus::Processing,
                    'attempts' => $event->attempts + 1,
                    'last_error' => null,
                ])->save();

                if ($result->refundStatus !== null || $result->refundReference !== null) {
                    return $this->processRefund($event, $gateway, $result);
                }

                if ($result->paymentStatus === null) {
                    $attempt = $this->findAttempt($gateway, $result);

                    if ($attempt !== null && $this->eventMatchesAttempt($result, $attempt)) {
                        $event->payment_attempt_id = $attempt->getKey();
                        $this->paymentIntentReferences->remember($attempt, $result->paymentIntentReference);
                    }

                    $event->forceFill([
                        'status' => WebhookEventStatus::Ignored,
                        'processed_at' => now(),
                    ])->save();

                    return ['event' => $event, 'notification' => null];
                }

                if ($event->refund_id !== null) {
                    $event->forceFill([
                        'status' => WebhookEventStatus::Failed,
                        'last_error' => __('payments.webhook_event_conflict'),
                        'processed_at' => now(),
                    ])->save();

                    return ['event' => $event, 'notification' => null];
                }

                $attempt = $this->findAttempt($gateway, $result);

                if ($attempt === null) {
                    $event->forceFill([
                        'status' => WebhookEventStatus::Pending,
                        'last_error' => __('payments.webhook_unmatched'),
                    ])->save();

                    return ['event' => $event, 'notification' => null];
                }

                $payment = Payment::withTrashed()->whereKey($attempt->payment_id)->lockForUpdate()->firstOrFail();
                $order = Order::withTrashed()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();

                if (! $this->validator->matchesAttempt(
                    attempt: $attempt,
                    payment: $payment,
                    order: $order,
                    amountMinor: $result->amountMinor,
                    currency: $result->currency,
                    metadata: $result->metadata,
                    providerReference: $result->paymentReference,
                    requireCompleteMetadata: $this->requiresCompleteMetadata($result),
                )) {
                    $event->forceFill([
                        'payment_attempt_id' => $attempt->getKey(),
                        'status' => WebhookEventStatus::Failed,
                        'last_error' => __('payments.webhook_payment_mismatch'),
                        'processed_at' => now(),
                    ])->save();

                    return ['event' => $event, 'notification' => null];
                }

                $event->payment_attempt_id = $attempt->getKey();

                if ($attempt->gateway_reference === null && $result->paymentReference !== null) {
                    $attempt->gateway_reference = $result->paymentReference;
                    $attempt->save();
                }

                $this->paymentIntentReferences->remember($attempt, $result->paymentIntentReference);

                $notification = null;

                if ($result->paymentStatus === PaymentAttemptStatus::Processing) {
                    $this->lifecycle->markProcessing($attempt, $payment);
                } elseif ($result->paymentStatus === PaymentAttemptStatus::Succeeded) {
                    if ($this->lifecycle->markSucceeded($attempt, $payment, $order)) {
                        $notification = ['type' => 'succeeded', 'payment_id' => (string) $payment->getKey()];
                    }
                } elseif ($result->paymentStatus === PaymentAttemptStatus::Failed) {
                    if ($this->lifecycle->markFailed($attempt, $payment, $order)) {
                        $notification = ['type' => 'failed', 'payment_id' => (string) $payment->getKey()];
                    }
                } elseif ($result->paymentStatus === PaymentAttemptStatus::Expired) {
                    if ($this->lifecycle->markExpired($attempt, $payment, $order)) {
                        $notification = ['type' => 'expired', 'payment_id' => (string) $payment->getKey()];
                    }
                }

                $event->forceFill([
                    'status' => WebhookEventStatus::Processed,
                    'processed_at' => now(),
                ])->save();

                return ['event' => $event, 'notification' => $notification];
            });
        } catch (Throwable $exception) {
            $this->markFailed($event);

            throw $exception;
        }

        if (is_array($processed['notification'])) {
            $notification = $processed['notification'];

            if ($notification['type'] === 'succeeded') {
                $this->notifications->paymentSucceeded($notification['payment_id']);
            } elseif ($notification['type'] === 'failed') {
                $this->notifications->paymentFailed($notification['payment_id']);
            } elseif ($notification['type'] === 'expired') {
                $this->notifications->paymentExpired($notification['payment_id']);
            } elseif ($notification['type'] === 'refund') {
                $this->notifications->refundStatusChanged($notification['refund_id']);
            }
        }

        if ($processed['event']->status === WebhookEventStatus::Failed) {
            $this->notifications->webhookFailed((string) $processed['event']->getKey());
        }

        return $processed['event'];
    }

    /**
     * @return array{event: WebhookEvent, notification: array<string, string>|null}
     */
    private function processRefund(WebhookEvent $event, PaymentGateway $gateway, WebhookResult $result): array
    {
        if ($event->refund_id === null && $event->payment_attempt_id !== null) {
            return $this->failRefundEvent($event, __('payments.webhook_event_conflict'));
        }

        if ($result->refundStatus === null) {
            Log::warning('Refund webhook received an unmapped provider status; state left unchanged.', [
                'event_id' => $result->eventId,
                'refund_reference' => $result->refundReference,
            ]);

            $event->forceFill([
                'status' => WebhookEventStatus::Ignored,
                'last_error' => __('payments.refund_status_unverifiable'),
                'processed_at' => now(),
            ])->save();

            return ['event' => $event, 'notification' => null];
        }

        $refund = $this->findRefund($gateway, $result);

        if ($refund === null) {
            $event->forceFill([
                'status' => WebhookEventStatus::Pending,
                'last_error' => __('payments.webhook_refund_unmatched'),
            ])->save();

            return ['event' => $event, 'notification' => null];
        }

        $attempt = PaymentAttempt::withTrashed()
            ->whereKey($refund->payment_attempt_id)
            ->lockForUpdate()
            ->first();
        $payment = Payment::withTrashed()
            ->whereKey($refund->payment_id)
            ->lockForUpdate()
            ->first();
        $order = $payment === null
            ? null
            : Order::withTrashed()->whereKey($payment->order_id)->lockForUpdate()->first();

        if ($attempt === null || $payment === null || $order === null) {
            return $this->failRefundEvent($event, __('payments.webhook_refund_mismatch'), $refund, $attempt);
        }

        if ($event->refund_id !== null && (string) $event->refund_id !== (string) $refund->getKey()) {
            return $this->failRefundEvent($event, __('payments.webhook_event_conflict'), $refund, $attempt);
        }

        if ((string) $attempt->gateway_id !== (string) $gateway->getKey()
            || (string) $attempt->payment_id !== (string) $payment->getKey()
            || ! $this->refundMatches($refund, $attempt, $payment, $order, $result)) {
            return $this->failRefundEvent($event, __('payments.webhook_refund_mismatch'), $refund, $attempt);
        }

        if ($refund->gateway_refund_id === null && is_string($result->refundReference) && trim($result->refundReference) !== '') {
            $refund->forceFill(['gateway_refund_id' => $result->refundReference])->save();
        }

        $event->forceFill([
            'payment_attempt_id' => $attempt->getKey(),
            'refund_id' => $refund->getKey(),
        ])->save();

        $this->paymentIntentReferences->remember($attempt, $result->paymentIntentReference);

        $notification = null;

        if ($this->lifecycle->applyRefundStatus($refund, $result->refundStatus, $payment, $order)) {
            $notification = ['type' => 'refund', 'refund_id' => (string) $refund->getKey()];
        }

        $event->forceFill([
            'status' => WebhookEventStatus::Processed,
            'processed_at' => now(),
        ])->save();

        return ['event' => $event, 'notification' => $notification];
    }

    /**
     * @return array{event: WebhookEvent, notification: null}
     */
    private function failRefundEvent(
        WebhookEvent $event,
        string $message,
        ?Refund $refund = null,
        ?PaymentAttempt $attempt = null,
    ): array {
        $updates = [
            'status' => WebhookEventStatus::Failed,
            'last_error' => $message,
            'processed_at' => now(),
        ];

        if ($refund !== null) {
            $updates['refund_id'] = $refund->getKey();
        }

        if ($attempt !== null) {
            $updates['payment_attempt_id'] = $attempt->getKey();
        }

        $event->forceFill($updates)->save();

        return ['event' => $event, 'notification' => null];
    }

    private function findRefund(PaymentGateway $gateway, WebhookResult $result): ?Refund
    {
        $refundId = $result->metadata['refund_id'] ?? null;

        if (is_string($refundId) && trim($refundId) !== '') {
            return Refund::withTrashed()
                ->whereKey($refundId)
                ->lockForUpdate()
                ->first();
        }

        if (! is_string($result->refundReference) || trim($result->refundReference) === '') {
            return null;
        }

        return Refund::withTrashed()
            ->where('gateway_refund_id', $result->refundReference)
            ->whereHas('paymentAttempt', fn ($query) => $query
                ->withTrashed()
                ->where('gateway_id', $gateway->getKey()))
            ->lockForUpdate()
            ->first();
    }

    private function refundMatches(
        Refund $refund,
        PaymentAttempt $attempt,
        Payment $payment,
        Order $order,
        WebhookResult $result,
    ): bool {
        $metadata = $result->metadata;

        if (isset($metadata['refund_id']) && $metadata['refund_id'] !== (string) $refund->getKey()) {
            return false;
        }

        if (isset($metadata['payment_id']) && $metadata['payment_id'] !== (string) $payment->getKey()) {
            return false;
        }

        if (isset($metadata['payment_attempt_id']) && $metadata['payment_attempt_id'] !== (string) $attempt->getKey()) {
            return false;
        }

        if (isset($metadata['order_id']) && $metadata['order_id'] !== (string) $order->getKey()) {
            return false;
        }

        if ($result->amountMinor === null || $result->amountMinor !== (int) $refund->amount) {
            return false;
        }

        if (! is_string($result->currency)
            || mb_strtoupper($result->currency) !== mb_strtoupper((string) $refund->currency)) {
            return false;
        }

        if (! is_string($result->refundReference) || trim($result->refundReference) === '') {
            return false;
        }

        if ($refund->gateway_refund_id !== null
            && trim((string) $refund->gateway_refund_id) !== ''
            && (string) $refund->gateway_refund_id !== $result->refundReference) {
            return false;
        }

        return true;
    }

    private function markFailed(WebhookEvent $event): void
    {
        try {
            $fresh = WebhookEvent::withTrashed()->whereKey($event->getKey())->first();

            if ($fresh === null || in_array($fresh->status, [WebhookEventStatus::Processed, WebhookEventStatus::Ignored], true)) {
                return;
            }

            $fresh->forceFill([
                'status' => WebhookEventStatus::Failed,
                'attempts' => $fresh->attempts + 1,
                'last_error' => __('payments.webhook_processing_failed'),
                'processed_at' => now(),
            ])->save();

            $this->notifications->webhookFailed((string) $fresh->getKey());
        } catch (Throwable $exception) {
            Log::warning('Stripe webhook failure state could not be persisted.', [
                'event_id' => (string) $event->getKey(),
                'exception_type' => $exception::class,
            ]);
        }
    }

    private function findAttempt(PaymentGateway $gateway, WebhookResult $result): ?PaymentAttempt
    {
        $attemptId = $result->metadata['payment_attempt_id'] ?? null;

        if (is_string($attemptId)) {
            return PaymentAttempt::query()
                ->whereKey($attemptId)
                ->where('gateway_id', $gateway->getKey())
                ->lockForUpdate()
                ->first();
        }

        if (! is_string($result->paymentReference)) {
            return null;
        }

        return PaymentAttempt::query()
            ->where('gateway_id', $gateway->getKey())
            ->where('gateway_reference', $result->paymentReference)
            ->lockForUpdate()
            ->first();
    }

    private function eventMatchesAttempt(WebhookResult $result, PaymentAttempt $attempt): bool
    {
        $payment = Payment::query()->withTrashed()->whereKey($attempt->payment_id)->first();
        $order = $payment === null ? null : Order::query()->withTrashed()->whereKey($payment->order_id)->first();

        if ($payment === null || $order === null) {
            return false;
        }

        return $this->validator->matchesAttempt(
            attempt: $attempt,
            payment: $payment,
            order: $order,
            amountMinor: $result->amountMinor,
            currency: $result->currency,
            metadata: $result->metadata,
            providerReference: $result->paymentReference,
            requireCompleteMetadata: $this->requiresCompleteMetadata($result),
        );
    }

    private function requiresCompleteMetadata(WebhookResult $result): bool
    {
        return str_starts_with($result->eventType, 'payment_intent.');
    }
}
