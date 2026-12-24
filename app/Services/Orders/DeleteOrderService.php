<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DeleteOrderService
{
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

            if (! $target->delete()) {
                throw new RuntimeException('Unable to delete the order.');
            }
        });
    }
}
