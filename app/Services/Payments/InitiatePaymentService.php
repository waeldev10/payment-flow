<?php

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway;
use App\Data\Payments\CheckoutSessionRequest;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\PaymentGatewayConfigurationException;
use App\Exceptions\PaymentInitiationException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\PaymentGateway as PaymentGatewayRecord;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class InitiatePaymentService
{
    public function __construct(
        private readonly PaymentGateway $paymentGateway,
        private readonly ReconcilePaymentAttemptService $reconciler,
    ) {}

    public function handle(string $orderId, User $customer): PaymentAttempt
    {
        $attempt = $this->findOrCreateAttempt($orderId, $customer);

        if (is_string($attempt->gateway_reference) && trim($attempt->gateway_reference) !== '') {
            $result = $this->reconciler->handle($attempt);

            if ($result['outcome'] === 'succeeded') {
                return $attempt->refresh();
            }

            if ($result['outcome'] === 'processing') {
                $attempt->refresh();

                if ($result['checkout_session_active']) {
                    return $attempt;
                }

                throw new PaymentInitiationException($result['message'] ?? __('payments.payment_pending'));
            }

            if ($result['outcome'] === 'unavailable') {
                throw new PaymentInitiationException($result['message'] ?? __('payments.provider_status_unavailable'));
            }

            $attempt = $this->findOrCreateAttempt($orderId, $customer);
        }

        if (is_string($attempt->checkout_url) && $attempt->checkout_url !== '') {
            return $attempt;
        }

        $attempt->loadMissing('payment.order');
        $payment = $attempt->payment;
        $order = $payment->order;
        $result = $this->paymentGateway->createCheckoutSession(new CheckoutSessionRequest(
            amountMinor: $payment->amount,
            currency: $payment->currency,
            paymentReference: $payment->payment_number,
            idempotencyKey: $attempt->idempotency_key,
            customerEmail: $order->customer_email,
            returnUrl: route('orders.payment.return', ['order' => $order->getKey(), 'result' => 'returned']),
            cancelUrl: route('orders.payment.return', ['order' => $order->getKey(), 'result' => 'cancelled']),
            metadata: [
                'order_id' => (string) $order->getKey(),
                'payment_id' => (string) $payment->getKey(),
                'payment_attempt_id' => (string) $attempt->getKey(),
            ],
        ));

        $attempt = DB::transaction(function () use ($attempt, $payment, $result): PaymentAttempt {
            $lockedAttempt = PaymentAttempt::query()->whereKey($attempt->getKey())->lockForUpdate()->firstOrFail();
            $lockedPayment = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ($result->accepted) {
                $lockedAttempt->forceFill([
                    'gateway_reference' => $result->providerReference,
                    'checkout_url' => $result->checkoutUrl,
                    'response_data' => ['accepted' => true],
                ])->save();

                return $lockedAttempt->refresh();
            }

            $lockedAttempt->forceFill([
                'status' => $result->uncertain ? PaymentAttemptStatus::Processing : PaymentAttemptStatus::Failed,
                'error_code' => $result->errorCode,
                'error_message' => $result->errorMessage,
                'response_data' => ['accepted' => false, 'uncertain' => $result->uncertain],
                'completed_at' => $result->uncertain ? null : now(),
            ])->save();

            if (! $result->uncertain && $lockedPayment->status !== PaymentStatus::Succeeded) {
                $lockedPayment->update(['status' => PaymentStatus::Failed]);
            }

            if ($result->uncertain) {
                return $lockedAttempt->refresh();
            }

            return $lockedAttempt->refresh();
        });

        if ($attempt->status === PaymentAttemptStatus::Failed) {
            throw new PaymentInitiationException(__('payments.provider_rejected'));
        }

        return $attempt;
    }

    private function findOrCreateAttempt(string $orderId, User $customer): PaymentAttempt
    {
        $gatewayCode = $this->paymentGateway->gatewayCode();

        return DB::transaction(function () use ($orderId, $customer, $gatewayCode): PaymentAttempt {
            $order = Order::query()
                ->whereKey($orderId)
                ->lockForUpdate()
                ->firstOrFail();

            if ((string) $order->user_id !== (string) $customer->getKey()) {
                throw new AuthorizationException;
            }

            Gate::forUser($customer)->authorize('view', $order);

            if ($order->status !== OrderStatus::Pending || $order->paid_at !== null) {
                throw new PaymentInitiationException(__('payments.order_not_payable'));
            }

            if ($order->total_amount <= 0 || ! in_array($order->currency, config('payment.supported_currencies', []), true)) {
                throw new PaymentInitiationException(__('payments.order_amount_invalid'));
            }

            $order->load('items');

            if ($order->items->isEmpty()) {
                throw new PaymentInitiationException(__('payments.order_items_missing'));
            }

            $payment = Payment::query()
                ->where('order_id', $order->getKey())
                ->latest()
                ->lockForUpdate()
                ->first();

            if ($payment?->status === PaymentStatus::Succeeded) {
                throw new PaymentInitiationException(__('payments.already_paid'));
            }

            $previousAttempt = $payment?->attempts()->latest('attempt_number')->lockForUpdate()->first();

            if ($previousAttempt?->status === PaymentAttemptStatus::Succeeded) {
                throw new PaymentInitiationException(__('payments.already_paid'));
            }

            if (in_array($previousAttempt?->status, [PaymentAttemptStatus::Processing, PaymentAttemptStatus::Pending], true)) {
                return $previousAttempt;
            }

            $gatewayCapabilities = $this->paymentGateway->capabilities();

            if (! $gatewayCapabilities->available) {
                Log::warning('Payment initiation blocked by gateway configuration.', [
                    'gateway_code' => $gatewayCode,
                    'reason_codes' => $gatewayCapabilities->configurationIssues,
                    'order_id' => $orderId,
                ]);

                throw new PaymentGatewayConfigurationException(__('payments.gateway_not_configured'));
            }

            $gateway = PaymentGatewayRecord::query()
                ->where('code', $gatewayCode)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if ($gateway === null) {
                Log::warning('Payment initiation blocked because the gateway is inactive or missing.', [
                    'gateway_code' => $gatewayCode,
                    'order_id' => $orderId,
                ]);

                throw new PaymentGatewayConfigurationException(__('payments.gateway_not_configured'));
            }

            if (! in_array($order->currency, $gateway->supported_currencies ?? [], true)
                || ! in_array($order->currency, $gatewayCapabilities->currencies, true)) {
                throw new PaymentInitiationException(__('payments.currency_unsupported'));
            }

            if ($payment?->status === PaymentStatus::Expired
                && ($previousAttempt === null
                    || (in_array($previousAttempt->status, [PaymentAttemptStatus::Expired, PaymentAttemptStatus::Cancelled], true)
                        && blank($previousAttempt->gateway_reference)
                        && blank($previousAttempt->checkout_url)))) {
                $payment = null;
            }

            if ($payment === null) {
                $payment = Payment::query()->create([
                    'order_id' => $order->getKey(),
                    'payment_number' => 'PAY-'.Str::upper((string) Str::ulid()),
                    'amount' => $order->total_amount,
                    'currency' => $order->currency,
                    'status' => PaymentStatus::Pending,
                ]);
            }

            $attemptNumber = (int) $payment->attempts()->withTrashed()->max('attempt_number') + 1;
            $attempt = $payment->attempts()->create([
                'gateway_id' => $gateway->getKey(),
                'attempt_number' => $attemptNumber,
                'status' => PaymentAttemptStatus::Processing,
                'idempotency_key' => (string) Str::ulid(),
                'request_data' => [
                    'amount_minor' => $payment->amount,
                    'currency' => $payment->currency,
                ],
                'initiated_at' => now(),
            ]);

            $payment->update(['status' => PaymentStatus::Processing]);

            return $attempt;
        });
    }
}
