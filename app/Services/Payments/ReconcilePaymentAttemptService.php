<?php

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway;
use App\Data\Payments\CheckoutSessionResult;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\PaymentGatewayConfigurationException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\PaymentGateway as PaymentGatewayRecord;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReconcilePaymentAttemptService
{
    public function __construct(
        private readonly PaymentGatewayRegistry $gateways,
        private readonly PaymentStateValidator $validator,
        private readonly PaymentLifecycleService $lifecycle,
        private readonly PaymentNotificationService $notifications,
        private readonly PaymentIntentReferenceService $paymentIntentReferences,
    ) {}

    /**
     * @return array{
     *     outcome: 'succeeded'|'processing'|'failed'|'expired'|'unavailable',
     *     checkout_session_active: bool,
     *     message: string|null
     * }
     */
    public function handle(PaymentAttempt $attempt): array
    {
        $freshAttempt = PaymentAttempt::query()
            ->with(['payment.order'])
            ->find($attempt->getKey());

        if ($freshAttempt === null || $freshAttempt->payment === null || $freshAttempt->payment->order === null) {
            return $this->result('unavailable', false, __('payments.provider_status_unavailable'));
        }

        $persistedOutcome = $this->persistedOutcome($freshAttempt, $freshAttempt->payment, $freshAttempt->payment->order);

        if ($persistedOutcome !== null) {
            return $this->result($persistedOutcome, false, null);
        }

        $reference = $freshAttempt->gateway_reference;

        if (! is_string($reference) || trim($reference) === '') {
            return $this->result('processing', false, null);
        }

        $lock = Cache::lock('payments:reconcile-attempt:'.$freshAttempt->getKey(), 15);

        if (! $lock->get()) {
            return $this->result('processing', false, __('payments.payment_verification_in_progress'));
        }

        try {
            $freshAttempt = PaymentAttempt::query()
                ->with(['payment.order'])
                ->find($freshAttempt->getKey());

            if ($freshAttempt === null || $freshAttempt->payment === null || $freshAttempt->payment->order === null) {
                return $this->result('unavailable', false, __('payments.provider_status_unavailable'));
            }

            $persistedOutcome = $this->persistedOutcome($freshAttempt, $freshAttempt->payment, $freshAttempt->payment->order);

            if ($persistedOutcome !== null) {
                return $this->result($persistedOutcome, false, null);
            }

            $adapter = $this->gatewayFor($freshAttempt);

            if ($adapter === null) {
                Log::warning('Payment reconciliation skipped because the gateway adapter is unavailable.', [
                    'payment_attempt_id' => (string) $freshAttempt->getKey(),
                ]);

                return $this->result('unavailable', false, __('payments.gateway_not_configured'));
            }

            try {
                $session = $adapter->retrieveCheckoutSession($reference);
            } catch (PaymentGatewayConfigurationException) {
                return $this->result('unavailable', false, __('payments.provider_status_unavailable'));
            } catch (Throwable $exception) {
                Log::error('Payment reconciliation failed unexpectedly.', [
                    'payment_attempt_id' => (string) $freshAttempt->getKey(),
                    'exception_type' => $exception::class,
                ]);

                return $this->result('unavailable', false, __('payments.provider_status_unavailable'));
            }

            if (! $session->retrieved) {
                return $this->result(
                    'unavailable',
                    false,
                    $session->errorMessage ?? __('payments.provider_status_unavailable'),
                );
            }

            $applied = DB::transaction(function () use ($freshAttempt, $session): array {
                $lockedAttempt = PaymentAttempt::query()
                    ->whereKey($freshAttempt->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $payment = Payment::query()
                    ->whereKey($lockedAttempt->payment_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $order = Order::query()
                    ->whereKey($payment->order_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $persistedOutcome = $this->persistedOutcome($lockedAttempt, $payment, $order);

                if ($persistedOutcome !== null) {
                    return [
                        'outcome' => $persistedOutcome,
                        'notification' => null,
                        'active' => false,
                        'message' => null,
                    ];
                }

                if (! $this->matches($lockedAttempt, $payment, $order, $session)) {
                    Log::warning('Retrieved payment session did not match local payment records.', [
                        'payment_attempt_id' => (string) $lockedAttempt->getKey(),
                    ]);

                    return [
                        'outcome' => 'unavailable',
                        'notification' => null,
                        'active' => false,
                        'message' => __('payments.payment_status_unverifiable'),
                    ];
                }

                if (is_string($session->checkoutUrl)
                    && $session->checkoutUrl !== ''
                    && blank($lockedAttempt->checkout_url)) {
                    $lockedAttempt->forceFill(['checkout_url' => $session->checkoutUrl])->save();
                }

                $this->paymentIntentReferences->remember($lockedAttempt, $session->paymentIntentReference);

                $notification = null;

                if ($session->status === PaymentAttemptStatus::Processing) {
                    $this->lifecycle->markProcessing($lockedAttempt, $payment);
                } elseif ($session->status === PaymentAttemptStatus::Succeeded) {
                    if ($this->lifecycle->markSucceeded($lockedAttempt, $payment, $order)) {
                        $notification = ['type' => 'succeeded', 'payment_id' => (string) $payment->getKey()];
                    }
                } elseif ($session->status === PaymentAttemptStatus::Failed) {
                    if ($this->lifecycle->markFailed($lockedAttempt, $payment, $order)) {
                        $notification = ['type' => 'failed', 'payment_id' => (string) $payment->getKey()];
                    }
                } elseif ($session->status === PaymentAttemptStatus::Expired) {
                    if ($this->lifecycle->markExpired($lockedAttempt, $payment, $order)) {
                        $notification = ['type' => 'expired', 'payment_id' => (string) $payment->getKey()];
                    }
                }

                $lockedAttempt->refresh();
                $payment->refresh();
                $order->refresh();

                $outcome = $this->persistedOutcome($lockedAttempt, $payment, $order) ?? 'processing';
                $active = $outcome === 'processing'
                    && $session->sessionStatus === 'open'
                    && filled($lockedAttempt->checkout_url);

                return [
                    'outcome' => $outcome,
                    'notification' => $notification,
                    'active' => $active,
                    'message' => null,
                ];
            });

            if (is_array($applied['notification'])) {
                $notification = $applied['notification'];

                if ($notification['type'] === 'succeeded') {
                    $this->notifications->paymentSucceeded($notification['payment_id']);
                } elseif ($notification['type'] === 'failed') {
                    $this->notifications->paymentFailed($notification['payment_id']);
                } elseif ($notification['type'] === 'expired') {
                    $this->notifications->paymentExpired($notification['payment_id']);
                }
            }

            return $this->result($applied['outcome'], $applied['active'], $applied['message']);
        } finally {
            $lock->release();
        }
    }

    private function gatewayFor(PaymentAttempt $attempt): ?PaymentGateway
    {
        $gatewayCode = PaymentGatewayRecord::withTrashed()
            ->whereKey($attempt->gateway_id)
            ->value('code');

        if (! is_string($gatewayCode) || $gatewayCode === '') {
            return null;
        }

        return $this->gateways->forCode($gatewayCode);
    }

    private function matches(
        PaymentAttempt $attempt,
        Payment $payment,
        Order $order,
        CheckoutSessionResult $session,
    ): bool {
        if ($session->providerReference === null
            || $attempt->gateway_reference === null
            || $session->providerReference !== $attempt->gateway_reference) {
            return false;
        }

        return $this->validator->matchesAttempt(
            attempt: $attempt,
            payment: $payment,
            order: $order,
            amountMinor: $session->amountMinor,
            currency: $session->currency,
            metadata: $session->metadata,
            providerReference: $session->providerReference,
            requireCompleteMetadata: true,
        );
    }

    private function persistedOutcome(PaymentAttempt $attempt, Payment $payment, Order $order): ?string
    {
        if ($attempt->status === PaymentAttemptStatus::Succeeded
            || in_array($payment->status, [PaymentStatus::Succeeded, PaymentStatus::PartiallyRefunded, PaymentStatus::Refunded], true)
            || in_array($order->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded, OrderStatus::Refunded], true)) {
            return 'succeeded';
        }

        if ($attempt->status === PaymentAttemptStatus::Expired || $payment->status === PaymentStatus::Expired) {
            return 'expired';
        }

        if (in_array($attempt->status, [PaymentAttemptStatus::Failed, PaymentAttemptStatus::Cancelled], true)
            || in_array($payment->status, [PaymentStatus::Failed, PaymentStatus::Cancelled], true)) {
            return 'failed';
        }

        return null;
    }

    /**
     * @param  'succeeded'|'processing'|'failed'|'expired'|'unavailable'  $outcome
     * @return array{
     *     outcome: 'succeeded'|'processing'|'failed'|'expired'|'unavailable',
     *     checkout_session_active: bool,
     *     message: string|null
     * }
     */
    private function result(string $outcome, bool $active, ?string $message): array
    {
        return [
            'outcome' => $outcome,
            'checkout_session_active' => $active,
            'message' => $message,
        ];
    }
}
