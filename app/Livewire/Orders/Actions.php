<?php

namespace App\Livewire\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\CancelOrderService;
use App\Services\Orders\DeleteOrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Actions extends Component
{
    #[Locked]
    public string $orderId;

    #[Locked]
    public string $context;

    public function mount(string $orderId, string $context): void
    {
        if (! in_array($context, ['storefront', 'dashboard'], true)) {
            abort(404);
        }

        $this->orderId = $orderId;
        $this->context = $context;

        $actor = $this->actor();
        $order = $this->resolveOrder($actor);
        Gate::forUser($actor)->authorize('view', $order);
    }

    public function cancel(CancelOrderService $service): void
    {
        $actor = $this->actor();
        $order = $this->resolveOrder($actor);

        try {
            $service->handle($order, $actor);
        } catch (ValidationException $exception) {
            $this->dispatch(
                'toast',
                type: 'error',
                title: 'تعذر إلغاء الطلب',
                message: $this->validationMessage($exception),
            );

            throw $exception;
        }

        session()->flash('toast', [
            'type' => 'success',
            'title' => 'تم الإلغاء',
            'message' => __('orders.cancelled'),
        ]);

        $this->redirectRoute($this->showRouteName(), ['order' => $order->getKey()], navigate: true);
    }

    public function delete(DeleteOrderService $service): void
    {
        $actor = $this->actor();
        $order = $this->resolveOrder($actor);

        try {
            $service->handle($order, $actor);
        } catch (ValidationException $exception) {
            $this->dispatch(
                'toast',
                type: 'error',
                title: 'تعذر حذف الطلب',
                message: $this->validationMessage($exception),
            );

            throw $exception;
        }

        session()->flash('toast', [
            'type' => 'success',
            'title' => 'تم الحذف',
            'message' => __('orders.deleted'),
        ]);

        $this->redirectRoute($this->indexRouteName(), navigate: true);
    }

    public function render(): View
    {
        $actor = $this->actor();
        $order = $this->resolveOrder($actor);
        Gate::forUser($actor)->authorize('view', $order);

        return view('livewire.orders.actions', [
            'orderNumber' => $order->order_number,
            'canCancel' => app(CancelOrderService::class)->canCancel($order),
            'canDelete' => $order->status === OrderStatus::Cancelled,
        ]);
    }

    private function actor(): User
    {
        $guard = $this->context === 'dashboard' ? 'admin' : 'web';
        $user = Auth::guard($guard)->user();

        if (! $user instanceof User) {
            abort(401);
        }

        if ($this->context === 'dashboard' && ! $user->role->isAdmin()) {
            abort(403);
        }

        return $user;
    }

    private function resolveOrder(User $actor): Order
    {
        $query = Order::query()->whereKey($this->orderId);

        if ($this->context === 'storefront') {
            $query->where('user_id', $actor->getKey());
        }

        return $query->firstOrFail();
    }

    private function showRouteName(): string
    {
        return $this->context === 'dashboard' ? 'dashboard.orders.show' : 'orders.show';
    }

    private function indexRouteName(): string
    {
        return $this->context === 'dashboard' ? 'dashboard.orders.index' : 'orders.index';
    }

    private function validationMessage(ValidationException $exception): string
    {
        return (string) (collect($exception->errors())->flatten()->first() ?? 'تعذر تنفيذ الإجراء.');
    }
}
