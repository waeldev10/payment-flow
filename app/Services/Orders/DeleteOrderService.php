<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DeleteOrderService
{
    /**
     * @var list<string>
     */
    public const UNSAFE_PAYMENT_STATUSES = [
        PaymentStatus::Processing->value,
        PaymentStatus::Succeeded->value,
        PaymentStatus::PartiallyRefunded->value,
        PaymentStatus::Refunded->value,
    ];

    /**
     * @var list<string>
     */
    public const UNSAFE_ATTEMPT_STATUSES = [
        PaymentAttemptStatus::Pending->value,
        PaymentAttemptStatus::Processing->value,
        PaymentAttemptStatus::Succeeded->value,
    ];

    /**
     * @var list<string>
     */
    public const UNSAFE_REFUND_STATUSES = [
        RefundStatus::Pending->value,
        RefundStatus::Processing->value,
        RefundStatus::Succeeded->value,
    ];

    public function canDelete(Order $order): bool
    {
        if ($order->status !== OrderStatus::Cancelled) {
            return false;
        }

        if (Payment::withTrashed()
            ->where('order_id', $order->getKey())
            ->whereIn('status', self::UNSAFE_PAYMENT_STATUSES)
            ->exists()) {
            return false;
        }

        if (PaymentAttempt::withTrashed()
            ->whereHas('payment', function ($query) use ($order): void {
                $query->withTrashed()->where('order_id', $order->getKey());
            })
            ->whereIn('status', self::UNSAFE_ATTEMPT_STATUSES)
            ->exists()) {
            return false;
        }

        return ! Refund::withTrashed()
            ->whereHas('payment', function ($query) use ($order): void {
                $query->withTrashed()->where('order_id', $order->getKey());
            })
            ->whereIn('status', self::UNSAFE_REFUND_STATUSES)
            ->exists();
    }

    public function handle(Order $order, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $order);

        DB::transaction(function () use ($order): void {
            $target = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($target->status !== OrderStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'order' => __('orders.delete_only_cancelled'),
                ]);
            }

            if (! $this->canDelete($target)) {
                throw ValidationException::withMessages([
                    'order' => __('orders.delete_unsafe_payment_state'),
                ]);
            }

            if (! $target->delete()) {
                throw new RuntimeException('Unable to delete the order.');
            }
        });
    }
}
