<?php

namespace App\Services\Orders;

use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderActivityNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Uid\Ulid;
use Throwable;

class NotifyOrderActivity
{
    public function dispatch(Order $order, string $operation, string $eventId): void
    {
        $orderId = (string) $order->getKey();
        $orderNumber = (string) $order->order_number;
        $customerId = (string) $order->user_id;
        $customerName = $order->user->name ?? 'مستخدم محذوف';
        $customerEmail = (string) $order->customer_email;

        DB::afterCommit(function () use ($orderId, $orderNumber, $customerId, $customerName, $customerEmail, $operation, $eventId): void {
            try {
                $admins = User::query()
                    ->where('role', UserRole::Admin->value)
                    ->get();

                foreach ($admins as $admin) {
                    try {
                        $notification = new OrderActivityNotification(
                            orderId: $orderId,
                            orderNumber: $orderNumber,
                            customerId: $customerId,
                            customerName: $customerName,
                            customerEmail: $customerEmail,
                            operation: $operation,
                            eventId: $eventId,
                        );
                        $identity = implode('|', [
                            $notification::class,
                            $orderId,
                            $operation,
                            $eventId,
                            (string) $admin->getKey(),
                        ]);
                        $notification->id = (string) Ulid::fromBinary(substr(hash('sha256', $identity, true), 0, 16));
                        $exists = $admin->notifications()
                            ->withTrashed()
                            ->where('type', $notification::class)
                            ->where('data->order_id', $orderId)
                            ->where('data->operation', $operation)
                            ->where('data->event_id', $eventId)
                            ->exists();

                        if (! $exists) {
                            $admin->notify($notification);
                        }
                    } catch (Throwable $exception) {
                        Log::warning('Order activity notification failed.', [
                            'operation' => $operation,
                            'order_id' => $orderId,
                            'admin_id' => (string) $admin->getKey(),
                            'exception_type' => $exception::class,
                        ]);
                    }
                }
            } catch (Throwable $exception) {
                Log::warning('Order activity recipients could not be loaded.', [
                    'operation' => $operation,
                    'order_id' => $orderId,
                    'exception_type' => $exception::class,
                ]);
            }
        });
    }
}
