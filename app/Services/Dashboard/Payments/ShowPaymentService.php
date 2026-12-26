<?php

namespace App\Services\Dashboard\Payments;

use App\Models\Payment;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Gate;

class ShowPaymentService
{
    /**
     * @return array{
     *     payment: Payment,
     *     webhookEvents: Collection<int, WebhookEvent>,
     *     notifications: Collection<int, DatabaseNotification>
     * }
     */
    public function handle(Payment $payment, User $admin): array
    {
        Gate::forUser($admin)->authorize('view', $payment);

        $payment->load([
            'order' => fn ($query) => $query->withTrashed()->with(['user' => fn ($userQuery) => $userQuery->withTrashed()]),
            'attempts' => fn ($query) => $query
                ->withTrashed()
                ->with(['gateway' => fn ($gatewayQuery) => $gatewayQuery->withTrashed()])
                ->orderByDesc('attempt_number'),
            'refunds' => fn ($query) => $query->withTrashed()->orderByDesc('created_at'),
        ]);

        $attemptIds = $payment->attempts->pluck('id')->all();
        $refundIds = $payment->refunds->pluck('id')->all();

        $webhookEvents = WebhookEvent::withTrashed()
            ->where(function ($query) use ($attemptIds, $refundIds): void {
                if ($attemptIds !== []) {
                    $query->whereIn('payment_attempt_id', $attemptIds);
                }

                if ($refundIds !== []) {
                    $method = $attemptIds === [] ? 'whereIn' : 'orWhereIn';
                    $query->{$method}('refund_id', $refundIds);
                }

                if ($attemptIds === [] && $refundIds === []) {
                    $query->whereRaw('1 = 0');
                }
            })
            ->with(['gateway' => fn ($query) => $query->withTrashed()])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $user = $payment->order?->user;
        $notificationRecords = $user === null
            ? new Collection
            : $user->notifications()
                ->where('data->payment_number', $payment->payment_number)
                ->latest()
                ->limit(20)
                ->get();

        return [
            'payment' => $payment,
            'webhookEvents' => $webhookEvents,
            'notifications' => $notificationRecords,
        ];
    }
}
