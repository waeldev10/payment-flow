<?php

namespace App\Services\Payments;

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\Refund;

class PaymentLifecycleService
{
    public function markProcessing(PaymentAttempt $attempt, Payment $payment): void
    {
        if (! in_array($attempt->status, [PaymentAttemptStatus::Pending, PaymentAttemptStatus::Processing], true)) {
            return;
        }

        if ($attempt->status !== PaymentAttemptStatus::Processing) {
            $attempt->forceFill(['status' => PaymentAttemptStatus::Processing])->save();
        }

        if ($payment->status === PaymentStatus::Pending) {
            $payment->forceFill(['status' => PaymentStatus::Processing])->save();
        }
    }

    public function markSucceeded(PaymentAttempt $attempt, Payment $payment, Order $order): bool
    {
        if (in_array($attempt->status, [PaymentAttemptStatus::Failed, PaymentAttemptStatus::Expired, PaymentAttemptStatus::Cancelled], true)) {
            return false;
        }

        if ($payment->status === PaymentStatus::Succeeded
            || in_array($payment->status, [PaymentStatus::PartiallyRefunded, PaymentStatus::Refunded], true)
            || $order->status !== OrderStatus::Pending) {
            return false;
        }

        $now = now();

        $attempt->forceFill([
            'status' => PaymentAttemptStatus::Succeeded,
            'completed_at' => $attempt->completed_at ?? $now,
            'error_code' => null,
            'error_message' => null,
        ])->save();

        $payment->forceFill([
            'status' => PaymentStatus::Succeeded,
            'paid_at' => $payment->paid_at ?? $now,
        ])->save();

        $order->forceFill([
            'status' => OrderStatus::Paid,
            'paid_at' => $order->paid_at ?? $now,
        ])->save();

        return true;
    }

    public function applyRefundStatus(Refund $refund, RefundStatus $status, Payment $payment, Order $order): bool
    {
        if ($refund->status === $status) {
            return false;
        }

        if (in_array($refund->status, [RefundStatus::Succeeded, RefundStatus::Failed, RefundStatus::Cancelled], true)) {
            return false;
        }

        $refund->forceFill([
            'status' => $status,
            'processed_at' => in_array($status, [RefundStatus::Succeeded, RefundStatus::Failed, RefundStatus::Cancelled], true)
                ? ($refund->processed_at ?? now())
                : null,
        ])->save();

        if ($status !== RefundStatus::Succeeded) {
            return true;
        }

        $succeededTotal = (int) Refund::withTrashed()
            ->where('payment_id', $payment->getKey())
            ->where('status', RefundStatus::Succeeded)
            ->sum('amount');

        $targetStatus = $succeededTotal >= (int) $payment->amount
            ? PaymentStatus::Refunded
            : PaymentStatus::PartiallyRefunded;

        if ($payment->status !== $targetStatus
            && in_array($payment->status, [PaymentStatus::Succeeded, PaymentStatus::PartiallyRefunded, PaymentStatus::Refunded], true)) {
            $payment->forceFill(['status' => $targetStatus])->save();
        }

        $targetOrderStatus = $targetStatus === PaymentStatus::Refunded
            ? OrderStatus::Refunded
            : OrderStatus::PartiallyRefunded;

        if ($order->status !== $targetOrderStatus
            && in_array($order->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded, OrderStatus::Refunded], true)) {
            $order->forceFill(['status' => $targetOrderStatus])->save();
        }

        return true;
    }

    public function markFailed(PaymentAttempt $attempt, Payment $payment, Order $order): bool
    {
        return $this->markUnsuccessful($attempt, $payment, $order, PaymentAttemptStatus::Failed, PaymentStatus::Failed);
    }

    public function markExpired(PaymentAttempt $attempt, Payment $payment, Order $order): bool
    {
        return $this->markUnsuccessful($attempt, $payment, $order, PaymentAttemptStatus::Expired, PaymentStatus::Expired);
    }

    private function markUnsuccessful(
        PaymentAttempt $attempt,
        Payment $payment,
        Order $order,
        PaymentAttemptStatus $attemptStatus,
        PaymentStatus $paymentStatus,
    ): bool {
        if (! in_array($attempt->status, [PaymentAttemptStatus::Pending, PaymentAttemptStatus::Processing], true)) {
            return false;
        }

        if ($payment->status === PaymentStatus::Succeeded
            || in_array($payment->status, [PaymentStatus::PartiallyRefunded, PaymentStatus::Refunded], true)
            || $order->status !== OrderStatus::Pending) {
            return false;
        }

        $paymentChanged = $payment->status !== $paymentStatus;

        $attempt->forceFill([
            'status' => $attemptStatus,
            'completed_at' => $attempt->completed_at ?? now(),
        ])->save();

        if ($paymentChanged) {
            $payment->forceFill(['status' => $paymentStatus])->save();
        }

        return $paymentChanged;
    }
}
