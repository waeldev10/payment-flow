<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

class ShowOrderPaymentService
{
    public function handle(Order $order, User $customer): Payment
    {
        if ((string) $order->user_id !== (string) $customer->getKey()) {
            throw new AuthorizationException;
        }

        Gate::forUser($customer)->authorize('view', $order);

        $payment = Payment::query()
            ->where('order_id', $order->getKey())
            ->with(['attempts' => fn ($query) => $query->orderByDesc('attempt_number')->limit(1)])
            ->latest()
            ->firstOrFail();
        $payment->setRelation('latestAttempt', $payment->attempts->first());

        return $payment;
    }
}
