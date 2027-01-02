<?php

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway as PaymentGatewayContract;
use App\Data\Payments\RefundRequest;
use App\Data\Payments\RefundResult;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Exceptions\PaymentGatewayConfigurationException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\PaymentGateway;
use App\Models\Refund;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class CreateRefundService
{
    public function __construct(
        private readonly PaymentGatewayRegistry $gateways,
        private readonly PaymentNotificationService $notifications,
    ) {}

    public function handle(Payment $payment, string $idempotencyKey, int $amountMinor, ?string $reason = null): Refund
    {
        if ($amountMinor <= 0) {
            throw ValidationException::withMessages([
                'amount' => __('payments.refund_amount_invalid'),
            ]);
        }

        $reason = $this->normalizeReason($reason);
        $existing = $this->findByIdempotencyKey($idempotencyKey);

        if ($existing !== null) {
            return $this->assertIdempotentReplay($existing, $payment, $amountMinor, $reason);
        }

        try {
            $reservation = DB::transaction(function () use ($payment, $idempotencyKey, $amountMinor, $reason): array {
                $lockedPayment = Payment::withTrashed()->whereKey($payment->getKey())->lockForUpdate()->first();

                if ($lockedPayment === null) {
                    throw ValidationException::withMessages([
                        'refund' => __('payments.refund_not_allowed'),
                    ]);
                }

                $existingLocked = Refund::withTrashed()
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existingLocked !== null) {
                    return ['existing' => $existingLocked];
                }

                if ($lockedPayment->trashed()
                    || ! in_array($lockedPayment->status, [PaymentStatus::Succeeded, PaymentStatus::PartiallyRefunded], true)) {
                    throw ValidationException::withMessages([
                        'refund' => __('payments.refund_not_allowed'),
                    ]);
                }

                $order = Order::withTrashed()->whereKey($lockedPayment->order_id)->lockForUpdate()->first();

                if ($order === null
                    || $order->trashed()
                    || ! in_array($order->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded], true)) {
                    throw ValidationException::withMessages([
                        'refund' => __('payments.refund_not_allowed'),
                    ]);
                }

                $attempt = PaymentAttempt::withTrashed()
                    ->where('payment_id', $lockedPayment->getKey())
                    ->where('status', PaymentAttemptStatus::Succeeded)
                    ->whereNotNull('gateway_reference')
                    ->where('gateway_reference', '!=', '')
                    ->orderByDesc('attempt_number')
                    ->lockForUpdate()
                    ->first();

                if ($attempt === null) {
                    throw ValidationException::withMessages([
                        'refund' => __('payments.refund_no_succeeded_attempt'),
                    ]);
                }

                $gatewayRecord = PaymentGateway::withTrashed()->whereKey($attempt->gateway_id)->first();
                $adapter = $gatewayRecord === null ? null : $this->gateways->forCode($gatewayRecord->code);

                if (! $adapter instanceof PaymentGatewayContract) {
                    throw ValidationException::withMessages([
                        'refund' => __('payments.refund_gateway_unavailable'),
                    ]);
                }

                $reservedAmount = (int) Refund::withTrashed()
                    ->where('payment_id', $lockedPayment->getKey())
                    ->whereIn('status', [RefundStatus::Pending, RefundStatus::Processing, RefundStatus::Succeeded])
                    ->sum('amount');

                $remainingAmount = (int) $lockedPayment->amount - $reservedAmount;

                if ($remainingAmount <= 0 || $amountMinor > $remainingAmount) {
                    throw ValidationException::withMessages([
                        'amount' => __('payments.refund_exceeds_remaining'),
                    ]);
                }

                $refund = Refund::query()->create([
                    'payment_id' => $lockedPayment->getKey(),
                    'payment_attempt_id' => $attempt->getKey(),
                    'amount' => $amountMinor,
                    'currency' => $lockedPayment->currency,
                    'status' => RefundStatus::Pending,
                    'reason' => $reason,
                    'idempotency_key' => $idempotencyKey,
                ]);

                $paymentIntentReference = is_array($attempt->response_data)
                    && is_string($attempt->response_data['payment_intent_reference'] ?? null)
                    ? $attempt->response_data['payment_intent_reference']
                    : null;

                return [
                    'refund' => $refund,
                    'adapter' => $adapter,
                    'request' => new RefundRequest(
                        providerReference: (string) $attempt->gateway_reference,
                        amountMinor: $amountMinor,
                        currency: (string) $lockedPayment->currency,
                        idempotencyKey: $idempotencyKey,
                        metadata: [
                            'order_id' => (string) $lockedPayment->order_id,
                            'payment_id' => (string) $lockedPayment->getKey(),
                            'payment_attempt_id' => (string) $attempt->getKey(),
                            'refund_id' => (string) $refund->getKey(),
                        ],
                        paymentIntentReference: $paymentIntentReference,
                    ),
                ];
            });
        } catch (UniqueConstraintViolationException) {
            $existing = $this->findByIdempotencyKey($idempotencyKey);

            if ($existing === null) {
                throw ValidationException::withMessages([
                    'idempotency_key' => __('payments.refund_idempotency_conflict'),
                ]);
            }

            return $this->assertIdempotentReplay($existing, $payment, $amountMinor, $reason);
        }

        if (isset($reservation['existing'])) {
            return $this->assertIdempotentReplay($reservation['existing'], $payment, $amountMinor, $reason);
        }

        /** @var Refund $refund */
        $refund = $reservation['refund'];
        /** @var PaymentGatewayContract $adapter */
        $adapter = $reservation['adapter'];
        /** @var RefundRequest $refundRequest */
        $refundRequest = $reservation['request'];

        $result = $this->requestRefund($adapter, $refundRequest);
        $refund = $this->updateAfterProvider($refund, $result);

        $this->notifications->refundStatusChanged((string) $refund->getKey());

        return $refund;
    }

    private function requestRefund(PaymentGatewayContract $adapter, RefundRequest $request): RefundResult
    {
        try {
            return $adapter->createRefund($request);
        } catch (PaymentGatewayConfigurationException $exception) {
            return new RefundResult(
                accepted: false,
                errorCode: 'gateway_not_configured',
                errorMessage: $exception->getMessage(),
            );
        } catch (Throwable $exception) {
            Log::error('Refund provider request failed unexpectedly.', [
                'refund_id' => $request->metadata['refund_id'] ?? null,
                'exception_type' => $exception::class,
            ]);

            return new RefundResult(
                accepted: false,
                uncertain: true,
                errorCode: 'provider_unavailable',
                errorMessage: __('payments.provider_outcome_uncertain'),
            );
        }
    }

    private function updateAfterProvider(Refund $refund, RefundResult $result): Refund
    {
        $status = $result->accepted || $result->uncertain
            ? RefundStatus::Processing
            : RefundStatus::Failed;

        $updates = [
            'status' => $status,
            'processed_at' => $status === RefundStatus::Failed ? now() : null,
        ];

        if (is_string($result->providerReference) && trim($result->providerReference) !== '') {
            $updates['gateway_refund_id'] = $result->providerReference;
        }

        $refund->forceFill($updates)->save();

        if ($result->uncertain) {
            Log::warning('Refund provider outcome is uncertain and remains processing.', [
                'refund_id' => (string) $refund->getKey(),
                'error_code' => $result->errorCode,
            ]);
        }

        return $refund->refresh();
    }

    private function findByIdempotencyKey(string $idempotencyKey): ?Refund
    {
        return Refund::withTrashed()
            ->where('idempotency_key', $idempotencyKey)
            ->first();
    }

    private function assertIdempotentReplay(
        Refund $existing,
        Payment $payment,
        int $amountMinor,
        ?string $reason,
    ): Refund {
        if ($existing->trashed()
            || (string) $existing->payment_id !== (string) $payment->getKey()
            || (int) $existing->amount !== $amountMinor
            || mb_strtoupper((string) $existing->currency) !== mb_strtoupper((string) $payment->currency)
            || $this->normalizeReason($existing->reason) !== $reason) {
            throw ValidationException::withMessages([
                'idempotency_key' => __('payments.refund_idempotency_conflict'),
            ]);
        }

        return $existing;
    }

    private function normalizeReason(?string $reason): ?string
    {
        if ($reason === null) {
            return null;
        }

        $reason = trim($reason);

        return $reason === '' ? null : $reason;
    }
}
