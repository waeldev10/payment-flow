<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

class HandlePaymentReturnService
{
    /**
     * @return array{order: Order, result: 'cancelled'|'returned', outcome: 'cancelled'|'expired'|'failed'|'processing'|'succeeded'}
     */
    public function handle(string $orderId, User $customer, string $result): array
    {
        $order = Order::query()->whereKey($orderId)->firstOrFail();

        if ((string) $order->user_id !== (string) $customer->getKey()) {
            throw new AuthorizationException;
        }

        Gate::forUser($customer)->authorize('view', $order);

        $payment = Payment::query()
            ->where('order_id', $order->getKey())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        $attempt = $payment === null
            ? null
            : PaymentAttempt::query()
                ->where('payment_id', $payment->getKey())
                ->orderByDesc('attempt_number')
                ->first();

        $succeeded = $order->status === OrderStatus::Paid
            || $payment?->status === PaymentStatus::Succeeded
            || $attempt?->status === PaymentAttemptStatus::Succeeded;

        if ($succeeded) {
            $outcome = 'succeeded';
        } elseif ($payment?->status === PaymentStatus::Failed || $attempt?->status === PaymentAttemptStatus::Failed) {
            $outcome = 'failed';
        } elseif ($payment?->status === PaymentStatus::Expired || $attempt?->status === PaymentAttemptStatus::Expired) {
            $outcome = 'expired';
        } elseif ($payment?->status === PaymentStatus::Cancelled
            || $attempt?->status === PaymentAttemptStatus::Cancelled
            || $result === 'cancelled') {
            $outcome = 'cancelled';
        } else {
            $outcome = 'processing';
        }

        return [
            'order' => $order,
            'result' => $outcome === 'cancelled' ? 'cancelled' : 'returned',
            'outcome' => $outcome,
        ];
    }
}
