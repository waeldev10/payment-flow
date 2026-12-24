<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\User;
use App\Notifications\OrderStatusChangedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CancelOrderService
{
    public function canCancel(Order $order): bool
    {
        if ($order->status !== OrderStatus::Pending || $order->paid_at !== null) {
            return false;
        }

        $hasUnsafePayment = Payment::withTrashed()
            ->where('order_id', $order->getKey())
            ->whereIn('status', [
                PaymentStatus::Processing->value,
                PaymentStatus::Succeeded->value,
                PaymentStatus::PartiallyRefunded->value,
                PaymentStatus::Refunded->value,
            ])
            ->exists();

        if ($hasUnsafePayment) {
            return false;
        }

        return ! PaymentAttempt::withTrashed()
            ->whereHas('payment', function ($query) use ($order): void {
                $query->withTrashed()->where('order_id', $order->getKey());
            })
            ->whereIn('status', [
                PaymentAttemptStatus::Pending->value,
                PaymentAttemptStatus::Processing->value,
                PaymentAttemptStatus::Succeeded->value,
            ])
            ->exists();
    }

    public function handle(Order $order, User $actor): Order
    {
        Gate::forUser($actor)->authorize('cancel', $order);

        return DB::transaction(function () use ($order, $actor): Order {
            $target = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->canCancel($target)) {
                throw ValidationException::withMessages([
                    'order' => __('orders.cannot_cancel'),
                ]);
            }

            $target->status = OrderStatus::Cancelled;

            if (! $target->save()) {
                throw new RuntimeException('Unable to cancel the order.');
            }

            $orderId = (string) $target->getKey();
            $orderNumber = (string) $target->order_number;

            app(NotifyOrderActivity::class)->dispatch($target, 'cancelled', (string) Str::ulid());

            $customer = User::query()->whereKey($target->user_id)->first();

            if ($customer !== null && ! $customer->is($actor)) {
                DB::afterCommit(function () use ($customer, $orderNumber, $orderId): void {
                    $customer->notify(new OrderStatusChangedNotification($orderNumber, OrderStatus::Cancelled, $orderId));
                });
            }

            return $target;
        });
    }
}
