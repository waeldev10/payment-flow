<?php

namespace App\Services\Payments;

use App\Data\Payments\WebhookResult;
use App\Enums\PaymentAttemptStatus;
use App\Enums\WebhookEventStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\PaymentGateway;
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
            $event = WebhookEvent::query()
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
                $event = WebhookEvent::query()->whereKey($event->getKey())->lockForUpdate()->firstOrFail();

                if ($event->status === WebhookEventStatus::Ignored
                    && $event->payment_attempt_id === null
                    && $event->refund_id === null
                    && $result->paymentStatus === null) {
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

                if ($result->paymentStatus === null) {
                    $attempt = $this->findAttempt($gateway, $result);

                    if ($attempt !== null && $this->eventMatchesAttempt($result, $attempt)) {
                        $event->payment_attempt_id = $attempt->getKey();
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

                $payment = Payment::query()->whereKey($attempt->payment_id)->lockForUpdate()->firstOrFail();
                $order = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();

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
            }
        }

        if ($processed['event']->status === WebhookEventStatus::Failed) {
            $this->notifications->webhookFailed((string) $processed['event']->getKey());
        }

        return $processed['event'];
    }

    private function markFailed(WebhookEvent $event): void
    {
        try {
            $fresh = WebhookEvent::query()->whereKey($event->getKey())->first();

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
