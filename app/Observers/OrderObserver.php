<?php

namespace App\Observers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Orders\NotifyOrderActivity;
use App\Services\Orders\SendOrderPaidEmailService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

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

    public function updated(Order $order): void
    {
        if (! $order->wasChanged('status')) {
            return;
        }

        $originalStatus = $order->getOriginal('status');

        if ($order->status !== OrderStatus::Paid || $originalStatus === OrderStatus::Paid) {
            return;
        }

        $orderId = (string) $order->getKey();

        DB::afterCommit(function () use ($orderId): void {
            try {
                app(SendOrderPaidEmailService::class)->handle($orderId);
            } catch (Throwable $exception) {
                Log::warning('Order paid email dispatch failed after order status update.', [
                    'order_id' => $orderId,
                    'exception_type' => $exception::class,
                ]);
            }
        });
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

    public function forceDeleted(Order $order): void
    {
        app(NotifyOrderActivity::class)->dispatch(
            $order,
            'permanent_delete',
            (string) $order->getKey(),
        );
    }
}
