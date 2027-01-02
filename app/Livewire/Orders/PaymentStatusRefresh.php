<?php

namespace App\Livewire\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\User;
use App\Services\Payments\PaymentToast;
use App\Services\Payments\RefreshPaymentStatusService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

class PaymentStatusRefresh extends Component
{
    private const MAX_POLL_ATTEMPTS = 20;

    #[Locked]
    public string $orderId;

    #[Locked]
    public string $layout;

    public bool $polling = false;

    public bool $pollTimedOut = false;

    #[Locked]
    public int $pollAttempts = 0;

    public function mount(string $orderId, string $layout = 'inline'): void
    {
        if (! in_array($layout, ['inline', 'full'], true)) {
            abort(404);
        }

        $this->orderId = $orderId;
        $this->layout = $layout;

        $actor = $this->actor();
        $order = $this->resolveOrder($actor);
        Gate::forUser($actor)->authorize('view', $order);

        $this->polling = $layout === 'full' && $this->hasActivePayment($order);
    }

    public function pollStatus(PaymentToast $toast): void
    {
        $actor = $this->actor();
        $order = $this->resolveOrder($actor);
        Gate::forUser($actor)->authorize('view', $order);

        $this->pollAttempts++;

        $outcome = $this->localOutcome($order);

        if (in_array($outcome, ['succeeded', 'failed', 'expired', 'cancelled'], true)) {
            $this->polling = false;
            session()->flash('payment_outcome', $outcome);
            session()->flash('toast', $toast->outcome($outcome));
            $this->redirectRoute('orders.show', ['order' => $order->getKey()], navigate: true);

            return;
        }

        if (! $this->hasActivePayment($order)) {
            $this->polling = false;

            return;
        }

        if ($this->pollAttempts >= self::MAX_POLL_ATTEMPTS) {
            $this->polling = false;
            $this->pollTimedOut = true;
        }
    }

    public function refresh(RefreshPaymentStatusService $service, PaymentToast $toast): void
    {
        $actor = $this->actor();
        $order = $this->resolveOrder($actor);
        Gate::forUser($actor)->authorize('view', $order);

        $rateLimitKey = 'payment-status-refresh:'.$actor->getKey().':'.$order->getKey();

        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            $seconds = max(1, RateLimiter::availableIn($rateLimitKey));
            $message = __('payments.payment_refresh_throttled', ['seconds' => $seconds]);
            session()->flash('payment_error', $message);
            session()->flash('toast', $toast->error($message));
            $this->redirectRoute('orders.show', ['order' => $order->getKey()], navigate: true);

            return;
        }

        RateLimiter::hit($rateLimitKey, 60);

        $result = $service->handle((string) $order->getKey(), $actor);
        $outcome = $result['outcome'];

        if ($result['message'] !== null || ! in_array($outcome, ['succeeded', 'processing', 'failed', 'expired'], true)) {
            $message = $result['message'] ?? __('payments.provider_status_unavailable');
            session()->flash('payment_error', $message);
            session()->flash('toast', $toast->error($message));
            $this->redirectRoute('orders.show', ['order' => $order->getKey()], navigate: true);

            return;
        }

        session()->flash('payment_outcome', $outcome);
        session()->flash('toast', $toast->outcome($outcome));

        if ($outcome === 'processing') {
            session()->flash('payment_pending', true);
        }

        $this->redirectRoute('orders.show', ['order' => $order->getKey()], navigate: true);
    }

    public function render(): View
    {
        return view('livewire.orders.payment-status-refresh');
    }

    private function actor(): User
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }

    private function resolveOrder(User $actor): Order
    {
        return Order::query()
            ->whereKey($this->orderId)
            ->where('user_id', $actor->getKey())
            ->firstOrFail();
    }

    private function hasActivePayment(Order $order): bool
    {
        if ($order->status !== OrderStatus::Pending) {
            return false;
        }

        $payment = $this->latestPayment($order);
        $attempt = $this->latestAttempt($payment);

        return $payment !== null
            && $attempt !== null
            && in_array($payment->status, [PaymentStatus::Pending, PaymentStatus::Processing], true)
            && in_array($attempt->status, [PaymentAttemptStatus::Pending, PaymentAttemptStatus::Processing], true);
    }

    private function localOutcome(Order $order): string
    {
        if ($order->status === OrderStatus::Paid) {
            return 'succeeded';
        }

        $payment = $this->latestPayment($order);
        $attempt = $this->latestAttempt($payment);

        if ($payment?->status === PaymentStatus::Succeeded || $attempt?->status === PaymentAttemptStatus::Succeeded) {
            return 'succeeded';
        }

        if ($payment?->status === PaymentStatus::Failed || $attempt?->status === PaymentAttemptStatus::Failed) {
            return 'failed';
        }

        if ($payment?->status === PaymentStatus::Expired || $attempt?->status === PaymentAttemptStatus::Expired) {
            return 'expired';
        }

        if ($payment?->status === PaymentStatus::Cancelled || $attempt?->status === PaymentAttemptStatus::Cancelled) {
            return 'cancelled';
        }

        return 'processing';
    }

    private function latestPayment(Order $order): ?Payment
    {
        return Payment::query()
            ->where('order_id', $order->getKey())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();
    }

    private function latestAttempt(?Payment $payment): ?PaymentAttempt
    {
        if ($payment === null) {
            return null;
        }

        return PaymentAttempt::query()
            ->where('payment_id', $payment->getKey())
            ->orderByDesc('attempt_number')
            ->first();
    }
}
