<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

class RestoreOrderService
{
    public function handle(Order $order, User $actor): void
    {
        Gate::forUser($actor)->authorize('restore', $order);

        DB::transaction(function () use ($order): void {
            $target = Order::onlyTrashed()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $target->restore()) {
                throw new RuntimeException('Unable to restore the order.');
            }
        });
    }
}
