<?php

namespace App\Services\Dashboard\Payments;

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\RefundStatus;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\Refund;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

class ShowPaymentService
{
    /**
     * @return array{
     *     payment: Payment,
     *     webhookEvents: Collection<int, WebhookEvent>,
     *     refundableAmount: int,
     *     canRefund: bool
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

        $reservedAmount = (int) $payment->refunds
            ->filter(fn (Refund $refund): bool => in_array($refund->status, [
                RefundStatus::Pending,
                RefundStatus::Processing,
                RefundStatus::Succeeded,
            ], true))
            ->sum('amount');

        $refundableAmount = max(0, (int) $payment->amount - $reservedAmount);

        $hasRefundableAttempt = $payment->attempts->contains(
            fn (PaymentAttempt $attempt): bool => $attempt->status === PaymentAttemptStatus::Succeeded
                && is_string($attempt->gateway_reference)
                && trim($attempt->gateway_reference) !== '',
        );

        $canRefund = $refundableAmount > 0
            && $hasRefundableAttempt
            && $payment->order !== null
            && ! $payment->order->trashed()
            && in_array($payment->order->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded], true)
            && Gate::forUser($admin)->allows('refund', $payment);

        return [
            'payment' => $payment,
            'webhookEvents' => $webhookEvents,
            'refundableAmount' => $refundableAmount,
            'canRefund' => $canRefund,
        ];
    }
}
