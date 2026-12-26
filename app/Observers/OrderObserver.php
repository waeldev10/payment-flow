<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\Orders\NotifyOrderActivity;
use Illuminate\Support\Str;

class OrderObserver
{
    public function created(Order $order): void
    {
        app(NotifyOrderActivity::class)->dispatch(
            $order,
            'created',
            (string) $order->getKey(),
        );
    }

    public function deleted(Order $order): void
    {
        if ($order->isForceDeleting()) {
            return;
        }

        $eventId = $order->deleted_at?->toIso8601String() ?? (string) Str::ulid();

        app(NotifyOrderActivity::class)->dispatch(
            $order,
            'soft_delete',
            $eventId,
        );
    }

    public function restored(Order $order): void
    {
        $eventId = $order->updated_at?->toIso8601String() ?? (string) Str::ulid();

        app(NotifyOrderActivity::class)->dispatch(
            $order,
            'restored',
            $eventId,
        );
    }

    public function forceDeleted(Order $order): void
    {
        app(NotifyOrderActivity::class)->dispatch(
            $order,
            'permanent_delete',
            (string) $order->getKey(),
        );
    }
}
