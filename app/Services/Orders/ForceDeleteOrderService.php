<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ForceDeleteOrderService
{
    public function handle(Order $order, User $actor): void
    {
        Gate::forUser($actor)->authorize('forceDelete', $order);

        DB::transaction(function () use ($order): void {
            $target = Order::onlyTrashed()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($target->status !== OrderStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'order' => __('orders.force_delete_only_cancelled'),
                ]);
            }

            if (Payment::withTrashed()->where('order_id', $target->getKey())->exists()) {
                throw ValidationException::withMessages([
                    'order' => __('orders.force_delete_has_payments'),
                ]);
            }

            try {
                $target->items()->withTrashed()->forceDelete();

                if (! $target->forceDelete()) {
                    throw new RuntimeException('Unable to permanently delete the order.');
                }
            } catch (QueryException) {
                throw ValidationException::withMessages([
                    'order' => __('orders.force_delete_blocked'),
                ]);
            }
        });
    }
}
