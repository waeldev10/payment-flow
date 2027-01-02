<?php

namespace App\Services\Payments;

use App\Contracts\Notifications\NotificationDelivery;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\UserRole;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Notifications\PaymentActivityNotification;
use App\Notifications\PaymentExpiredNotification;
use App\Notifications\PaymentFailedNotification;
use App\Notifications\PaymentSucceededNotification;
use App\Notifications\RefundStatusChangedNotification;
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
        ))->afterCommit(), PaymentStatus::Succeeded);
    }

    public function paymentFailed(string $paymentId): void
    {
        $this->sendToCustomer($paymentId, 'failed', fn (Payment $payment, User $user): Notification => (new PaymentFailedNotification(
            orderNumber: (string) $payment->order->order_number,
            orderId: (string) $payment->order->getKey(),
            paymentNumber: (string) $payment->payment_number,
            amount: (int) $payment->amount,
            currency: (string) $payment->currency,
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
        ))->afterCommit());
    }

    public function refundStatusChanged(string $refundId): void
    {
        $refund = Refund::withTrashed()
            ->with([
                'payment' => fn ($query) => $query
                    ->withTrashed()
                    ->with(['order' => fn ($orderQuery) => $orderQuery->withTrashed()->select(['id', 'user_id', 'order_number'])]),
            ])
            ->whereKey($refundId)
            ->first();

        if ($refund === null || $refund->payment === null || $refund->payment->order === null) {
            return;
        }

        $status = $refund->status;

        if (! $status instanceof RefundStatus) {
            return;
        }

        $orderNumber = (string) $refund->payment->order->order_number;
        $paymentNumber = (string) $refund->payment->payment_number;

        $this->sendToAdmins(
            new RefundStatusChangedNotification(
                orderNumber: $orderNumber,
                status: $status->value,
                admin: true,
                refundId: (string) $refund->getKey(),
                paymentNumber: $paymentNumber,
            ),
            'refund|'.$refund->getKey().'|'.$status->value,
            'refund_status_changed',
        );

        $user = User::query()->whereKey($refund->payment->order->user_id)->first();

        if ($user === null) {
            return;
        }

        $notification = new RefundStatusChangedNotification(
            orderNumber: $orderNumber,
            status: $status->value,
            admin: false,
            refundId: (string) $refund->getKey(),
            paymentNumber: $paymentNumber,
        );

        if ($user->notifications()
            ->withTrashed()
            ->where('type', $notification::class)
            ->where('data->refund_id', (string) $refund->getKey())
            ->where('data->status', $status->value)
            ->exists()) {
            return;
        }

        try {
            $this->delivery->send($user, $notification);
        } catch (Throwable $exception) {
            Log::warning('Refund notification delivery failed after refund processing.', [
                'refund_id' => (string) $refund->getKey(),
                'status' => $status->value,
                'exception_type' => $exception::class,
            ]);
        }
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
    private function sendToCustomer(string $paymentId, string $type, callable $notificationFactory, ?PaymentStatus $requiredStatus = null): void
    {
        $payment = Payment::withTrashed()
            ->with(['order' => fn ($query) => $query->withTrashed()->select(['id', 'user_id', 'order_number'])])
            ->whereKey($paymentId)
            ->first();

        if ($payment === null || $payment->order === null) {
            return;
        }

        if ($requiredStatus !== null && $payment->status !== $requiredStatus) {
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
            ->withTrashed()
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

    private function sendToAdmins(Notification $notification, string $identity, ?string $operation = null): void
    {
        $operation ??= $notification instanceof PaymentActivityNotification
            ? $notification->operation
            : 'payment_notification';

        DB::afterCommit(function () use ($notification, $identity, $operation): void {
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
                            'operation' => $operation,
                            'admin_id' => (string) $admin->getKey(),
                            'exception_type' => $exception::class,
                        ]);
                    }
                }
            } catch (Throwable $exception) {
                Log::warning('Payment activity notification recipients could not be loaded.', [
                    'operation' => $operation,
                    'exception_type' => $exception::class,
                ]);
            }
        });
    }
}
