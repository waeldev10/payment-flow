<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

class RefreshPaymentStatusService
{
    public function __construct(
        private readonly ReconcilePaymentAttemptService $reconciler,
    ) {}

    /**
     * @return array{
     *     outcome: 'succeeded'|'processing'|'failed'|'expired'|'unavailable',
     *     message: string|null
     * }
     */
    public function handle(string $orderId, User $customer): array
    {
        $order = Order::query()->whereKey($orderId)->firstOrFail();

        if ((string) $order->user_id !== (string) $customer->getKey()) {
            throw new AuthorizationException;
        }

        Gate::forUser($customer)->authorize('view', $order);

        $payment = Payment::query()
            ->where('order_id', $order->getKey())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if ($payment === null) {
            return [
                'outcome' => 'unavailable',
                'message' => __('payments.payment_status_no_payment'),
            ];
        }

        Gate::forUser($customer)->authorize('viewForCustomer', $payment);

        $attempt = PaymentAttempt::query()
            ->where('payment_id', $payment->getKey())
            ->orderByDesc('attempt_number')
            ->first();

        if ($attempt === null) {
            return [
                'outcome' => 'unavailable',
                'message' => __('payments.payment_status_no_attempt'),
            ];
        }

        $result = $this->reconciler->handle($attempt);

        return [
            'outcome' => $result['outcome'],
            'message' => $result['message'],
        ];
    }
}
