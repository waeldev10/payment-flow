<?php

namespace App\Services\Payments;

use App\Contracts\Notifications\NotificationDelivery;
use App\Enums\UserRole;
use App\Models\Payment;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Notifications\PaymentActivityNotification;
use App\Notifications\PaymentExpiredNotification;
use App\Notifications\PaymentFailedNotification;
use App\Notifications\PaymentSucceededNotification;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Uid\Ulid;
use Throwable;

class PaymentNotificationService
{
    public function __construct(
        private readonly NotificationDelivery $delivery,
    ) {}

    public function paymentSucceeded(string $paymentId): void
    {
        $this->sendToCustomer($paymentId, 'succeeded', fn (Payment $payment, User $user): Notification => (new PaymentSucceededNotification(
            orderId: (string) $payment->order->getKey(),
            orderNumber: (string) $payment->order->order_number,
            paymentNumber: (string) $payment->payment_number,
            amount: (int) $payment->amount,
            currency: (string) $payment->currency,
            recipientEmail: $payment->order->customer_email,
        ))->afterCommit());
    }

    public function paymentFailed(string $paymentId): void
    {
        $this->sendToCustomer($paymentId, 'failed', fn (Payment $payment, User $user): Notification => (new PaymentFailedNotification(
            orderNumber: (string) $payment->order->order_number,
            orderId: (string) $payment->order->getKey(),
            paymentNumber: (string) $payment->payment_number,
            amount: (int) $payment->amount,
            currency: (string) $payment->currency,
            recipientEmail: $payment->order->customer_email,
        ))->afterCommit());
    }

    public function paymentExpired(string $paymentId): void
    {
        $this->sendToCustomer($paymentId, 'expired', fn (Payment $payment, User $user): Notification => (new PaymentExpiredNotification(
            orderId: (string) $payment->order->getKey(),
            orderNumber: (string) $payment->order->order_number,
            paymentNumber: (string) $payment->payment_number,
            amount: (int) $payment->amount,
            currency: (string) $payment->currency,
            recipientEmail: $payment->order->customer_email,
        ))->afterCommit());
    }

    public function webhookFailed(string $webhookEventId): void
    {
        $event = WebhookEvent::withTrashed()
            ->with(['gateway' => fn ($query) => $query->withTrashed()])
            ->whereKey($webhookEventId)
            ->first();

        if ($event === null) {
            return;
        }

        $this->sendToAdmins(
            new PaymentActivityNotification(
                operation: 'webhook_failed',
                gatewayName: (string) ($event->gateway?->name ?? 'غير متاحة'),
                webhookEventId: (string) $event->getKey(),
                webhookEventType: (string) $event->event_type,
            ),
            'webhook_failed|'.$event->getKey(),
        );
    }

    /**
     * @param  callable(Payment, User): Notification  $notificationFactory
     */
    private function sendToCustomer(string $paymentId, string $type, callable $notificationFactory): void
    {
        $payment = Payment::withTrashed()
            ->with(['order' => fn ($query) => $query->withTrashed()->select(['id', 'user_id', 'order_number', 'customer_email'])])
            ->whereKey($paymentId)
            ->first();

        if ($payment === null || $payment->order === null) {
            return;
        }

        $this->sendToAdmins(
            new PaymentActivityNotification(
                operation: $type,
                paymentId: (string) $payment->getKey(),
                paymentNumber: (string) $payment->payment_number,
                orderId: (string) $payment->order->getKey(),
                orderNumber: (string) $payment->order->order_number,
            ),
            'payment|'.$type.'|'.$payment->getKey(),
        );

        $user = User::query()->whereKey($payment->order->user_id)->first();

        if ($user === null) {
            return;
        }

        $notification = $notificationFactory($payment, $user);

        if ($user->notifications()
            ->where('type', $notification::class)
            ->where('data->payment_number', $payment->payment_number)
            ->exists()) {
            return;
        }

        try {
            $this->delivery->send($user, $notification);
        } catch (Throwable $exception) {
            Log::warning('Payment notification delivery failed after payment processing.', [
                'notification_type' => $type,
                'payment_id' => $paymentId,
                'exception_type' => $exception::class,
            ]);
        }
    }

    private function sendToAdmins(PaymentActivityNotification $notification, string $identity): void
    {
        DB::afterCommit(function () use ($notification, $identity): void {
            try {
                $admins = User::query()
                    ->where('role', UserRole::Admin->value)
                    ->get();

                foreach ($admins as $admin) {
                    try {
                        $adminNotification = clone $notification;
                        $dedupe = implode('|', [
                            $notification::class,
                            $identity,
                            (string) $admin->getKey(),
                        ]);
                        $adminNotification->id = (string) Ulid::fromBinary(substr(hash('sha256', $dedupe, true), 0, 16));

                        $exists = $admin->notifications()
                            ->withTrashed()
                            ->whereKey($adminNotification->id)
                            ->exists();

                        if (! $exists) {
                            $admin->notify($adminNotification);
                        }
                    } catch (Throwable $exception) {
                        Log::warning('Payment activity notification failed.', [
                            'operation' => $notification->operation,
                            'admin_id' => (string) $admin->getKey(),
                            'exception_type' => $exception::class,
                        ]);
                    }
                }
            } catch (Throwable $exception) {
                Log::warning('Payment activity notification recipients could not be loaded.', [
                    'operation' => $notification->operation,
                    'exception_type' => $exception::class,
                ]);
            }
        });
    }
}
