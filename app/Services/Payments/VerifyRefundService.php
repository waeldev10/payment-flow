<?php

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway as PaymentGatewayContract;
use App\Data\Payments\RefundRetrievalResult;
use App\Enums\PaymentAttemptStatus;
use App\Enums\RefundStatus;
use App\Exceptions\PaymentGatewayConfigurationException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\PaymentGateway;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Throwable;

class VerifyRefundService
{
    public function __construct(
        private readonly PaymentGatewayRegistry $gateways,
        private readonly PaymentLifecycleService $lifecycle,
        private readonly PaymentNotificationService $notifications,
        private readonly PaymentIntentReferenceService $paymentIntentReferences,
    ) {}

    /**
     * @return array{outcome: string, changed: bool, message: string}
     */
    public function handle(Refund $refund, User $actor): array
    {
        Gate::forUser($actor)->authorize('verify', $refund);

        $freshRefund = Refund::withTrashed()->whereKey($refund->getKey())->first();

        if ($freshRefund === null || $freshRefund->trashed()) {
            return $this->result(null, false, __('payments.refund_verification_unavailable'));
        }

        if ($freshRefund->status !== RefundStatus::Processing) {
            return $this->result($freshRefund->status, false, __('payments.refund_already_resolved'));
        }

        $gatewayRefundId = is_string($freshRefund->gateway_refund_id)
            ? trim($freshRefund->gateway_refund_id)
            : '';

        if ($gatewayRefundId === '') {
            Log::warning('Refund verification skipped because the provider refund reference is missing.', [
                'refund_id' => (string) $freshRefund->getKey(),
            ]);

            return $this->result(RefundStatus::Processing, false, __('payments.refund_verification_no_reference'));
        }

        $lock = Cache::lock('refunds:verify:'.$freshRefund->getKey(), 15);

        if (! $lock->get()) {
            return $this->result(RefundStatus::Processing, false, __('payments.payment_verification_in_progress'));
        }

        try {
            $freshRefund = Refund::withTrashed()
                ->with([
                    'paymentAttempt' => fn ($query) => $query->withTrashed(),
                    'payment' => fn ($query) => $query->withTrashed(),
                ])
                ->whereKey($freshRefund->getKey())
                ->first();

            if ($freshRefund === null || $freshRefund->trashed()) {
                return $this->result(null, false, __('payments.refund_verification_unavailable'));
            }

            if ($freshRefund->status !== RefundStatus::Processing) {
                return $this->result($freshRefund->status, false, __('payments.refund_already_resolved'));
            }

            $gatewayRefundId = is_string($freshRefund->gateway_refund_id)
                ? trim($freshRefund->gateway_refund_id)
                : '';
            $attempt = $freshRefund->paymentAttempt;
            $payment = $freshRefund->payment;

            if ($gatewayRefundId === '') {
                return $this->result(RefundStatus::Processing, false, __('payments.refund_verification_no_reference'));
            }

            if ($attempt === null || $payment === null) {
                Log::warning('Refund verification skipped because local provider context is incomplete.', [
                    'refund_id' => (string) $freshRefund->getKey(),
                    'has_attempt' => $attempt !== null,
                    'has_payment' => $payment !== null,
                ]);

                return $this->result(RefundStatus::Processing, false, __('payments.refund_verification_unavailable'));
            }

            if ((string) $attempt->payment_id !== (string) $payment->getKey()
                || (string) $freshRefund->payment_attempt_id !== (string) $attempt->getKey()
                || $attempt->status !== PaymentAttemptStatus::Succeeded) {
                Log::warning('Refund verification skipped because the linked payment attempt is invalid.', [
                    'refund_id' => (string) $freshRefund->getKey(),
                    'payment_attempt_id' => (string) $attempt->getKey(),
                    'attempt_status' => $attempt->status?->value,
                ]);

                return $this->result(RefundStatus::Processing, false, __('payments.refund_attempt_invalid'));
            }

            $adapter = $this->gatewayFor($attempt);

            if ($adapter === null) {
                Log::warning('Refund verification skipped because the gateway adapter is unavailable.', [
                    'refund_id' => (string) $freshRefund->getKey(),
                    'payment_attempt_id' => (string) $attempt->getKey(),
                ]);

                return $this->result(RefundStatus::Processing, false, __('payments.refund_verification_unavailable'));
            }

            $order = Order::withTrashed()->whereKey($payment->order_id)->first();

            if ($order === null) {
                return $this->result(RefundStatus::Processing, false, __('payments.refund_verification_unavailable'));
            }

            $resolvedIntent = $this->paymentIntentReferences->resolveForRefund(
                refund: $freshRefund,
                attempt: $attempt,
                payment: $payment,
                order: $order,
                adapter: $adapter,
            );

            if ($resolvedIntent['error'] !== null || $resolvedIntent['reference'] === null) {
                return $this->result(
                    RefundStatus::Processing,
                    false,
                    $resolvedIntent['error'] ?? __('payments.refund_payment_intent_missing'),
                );
            }

            $expectedPaymentIntent = $resolvedIntent['reference'];

            try {
                $retrieved = $adapter->retrieveRefund($gatewayRefundId);
            } catch (PaymentGatewayConfigurationException) {
                return $this->result(RefundStatus::Processing, false, __('payments.provider_status_unavailable'));
            } catch (Throwable $exception) {
                Log::error('Refund verification failed unexpectedly.', [
                    'refund_id' => (string) $freshRefund->getKey(),
                    'exception_type' => $exception::class,
                ]);

                return $this->result(RefundStatus::Processing, false, __('payments.provider_status_unavailable'));
            }

            if (! $retrieved->retrieved) {
                return $this->result(
                    RefundStatus::Processing,
                    false,
                    $retrieved->errorMessage ?? __('payments.provider_status_unavailable'),
                );
            }

            if ($retrieved->status === null) {
                Log::warning('Refund verification received an unmapped provider status.', [
                    'refund_id' => (string) $freshRefund->getKey(),
                    'provider_status' => $retrieved->providerStatus,
                ]);

                return $this->result(RefundStatus::Processing, false, __('payments.refund_status_unverifiable'));
            }

            if (! $this->matches($freshRefund, $attempt, $payment, $expectedPaymentIntent, $gatewayRefundId, $retrieved)) {
                Log::warning('Retrieved provider refund did not match local refund records.', [
                    'refund_id' => (string) $freshRefund->getKey(),
                    'provider_reference' => $gatewayRefundId,
                ]);

                return $this->result(RefundStatus::Processing, false, __('payments.refund_status_unverifiable'));
            }

            $applied = DB::transaction(function () use ($freshRefund, $retrieved, $gatewayRefundId): array {
                $lockedRefund = Refund::withTrashed()
                    ->whereKey($freshRefund->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($lockedRefund === null || $lockedRefund->trashed()) {
                    return [
                        'outcome' => null,
                        'changed' => false,
                        'notification' => null,
                        'message' => __('payments.refund_verification_unavailable'),
                    ];
                }

                if ($lockedRefund->status !== RefundStatus::Processing) {
                    return [
                        'outcome' => $lockedRefund->status,
                        'changed' => false,
                        'notification' => null,
                        'message' => __('payments.refund_already_resolved'),
                    ];
                }

                if (trim((string) $lockedRefund->gateway_refund_id) !== $gatewayRefundId) {
                    Log::warning('Refund verification was discarded because the provider reference changed.', [
                        'refund_id' => (string) $lockedRefund->getKey(),
                    ]);

                    return [
                        'outcome' => RefundStatus::Processing,
                        'changed' => false,
                        'notification' => null,
                        'message' => __('payments.refund_status_unverifiable'),
                    ];
                }

                $lockedPayment = Payment::withTrashed()
                    ->whereKey($lockedRefund->payment_id)
                    ->lockForUpdate()
                    ->first();
                $lockedOrder = $lockedPayment === null
                    ? null
                    : Order::withTrashed()->whereKey($lockedPayment->order_id)->lockForUpdate()->first();

                if ($lockedPayment === null || $lockedOrder === null) {
                    return [
                        'outcome' => RefundStatus::Processing,
                        'changed' => false,
                        'notification' => null,
                        'message' => __('payments.refund_verification_unavailable'),
                    ];
                }

                $changed = $this->lifecycle->applyRefundStatus(
                    $lockedRefund,
                    $retrieved->status,
                    $lockedPayment,
                    $lockedOrder,
                );

                return [
                    'outcome' => $lockedRefund->status,
                    'changed' => $changed,
                    'notification' => $changed ? (string) $lockedRefund->getKey() : null,
                    'message' => null,
                ];
            });

            if (is_string($applied['notification'])) {
                $this->notifications->refundStatusChanged($applied['notification']);
            }

            if (is_string($applied['message'])) {
                return $this->result($applied['outcome'], $applied['changed'], $applied['message']);
            }

            $message = match ($applied['outcome']) {
                RefundStatus::Succeeded => __('payments.refund_verification_succeeded'),
                RefundStatus::Failed => __('payments.refund_verification_failed'),
                RefundStatus::Cancelled => __('payments.refund_verification_cancelled'),
                default => __('payments.refund_verification_processing'),
            };

            return $this->result($applied['outcome'], $applied['changed'], $message);
        } finally {
            $lock->release();
        }
    }

    private function gatewayFor(PaymentAttempt $attempt): ?PaymentGatewayContract
    {
        $gatewayCode = PaymentGateway::withTrashed()
            ->whereKey($attempt->gateway_id)
            ->value('code');

        if (! is_string($gatewayCode) || $gatewayCode === '') {
            return null;
        }

        return $this->gateways->forCode($gatewayCode);
    }

    private function matches(
        Refund $refund,
        PaymentAttempt $attempt,
        Payment $payment,
        string $expectedPaymentIntent,
        string $gatewayRefundId,
        RefundRetrievalResult $result,
    ): bool {
        if (! is_string($result->providerReference) || $result->providerReference !== $gatewayRefundId) {
            return false;
        }

        if (! is_string($result->paymentIntentReference)
            || $result->paymentIntentReference !== $expectedPaymentIntent) {
            return false;
        }

        if ($result->amountMinor === null || $result->amountMinor !== (int) $refund->amount) {
            return false;
        }

        if (! is_string($result->currency)
            || mb_strtoupper($result->currency) !== mb_strtoupper((string) $refund->currency)) {
            return false;
        }

        $expectedMetadata = [
            'refund_id' => (string) $refund->getKey(),
            'payment_id' => (string) $payment->getKey(),
            'payment_attempt_id' => (string) $attempt->getKey(),
            'order_id' => (string) $payment->order_id,
        ];

        foreach ($expectedMetadata as $key => $expected) {
            if (isset($result->metadata[$key]) && $result->metadata[$key] !== $expected) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{outcome: string, changed: bool, message: string}
     */
    private function result(?RefundStatus $status, bool $changed, string $message): array
    {
        return [
            'outcome' => $status?->value ?? 'unavailable',
            'changed' => $changed,
            'message' => $message,
        ];
    }
}
