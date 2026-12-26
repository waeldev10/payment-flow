<?php

namespace App\Livewire\Dashboard\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\DeleteOrderService;
use App\Services\Orders\ForceDeleteOrderService;
use App\Services\Orders\ListOrdersService;
use App\Services\Orders\RestoreOrderService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * @property-read LengthAwarePaginator<int, Order> $orders
 */
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'status', except: '')]
    public string $status = '';

    #[Url(as: 'from', except: '')]
    public string $dateFrom = '';

    #[Url(as: 'to', except: '')]
    public string $dateTo = '';

    #[Url(as: 'tab', except: 'orders')]
    public string $tab = 'orders';

    public function mount(): void
    {
        $this->authorizeForUser($this->admin(), 'viewAny', Order::class);

        if (! in_array($this->tab, ['orders', 'deleted'], true)) {
            $this->tab = 'orders';
        }

        $this->sanitizeUrlFilters();
    }

    public function updatedSearch(): void
    {
        $this->validateOnly('search', ['search' => ['nullable', 'string', 'max:255']]);
        $this->resetPage();
        unset($this->orders);
    }

    public function updatedTab(): void
    {
        if (! in_array($this->tab, ['orders', 'deleted'], true)) {
            $this->tab = 'orders';
        }

        $this->resetPage();
        unset($this->orders);
    }

    public function applyFilters(string $status, string $dateFrom, string $dateTo): void
    {
        $dateFrom = trim($dateFrom);
        $dateTo = trim($dateTo);

        $rules = [
            'status' => ['present', 'string', Rule::in(['', ...array_column(OrderStatus::cases(), 'value')])],
            'dateFrom' => ['nullable', 'date_format:Y-m-d'],
            'dateTo' => ['nullable', 'date_format:Y-m-d'],
        ];

        if ($dateFrom !== '') {
            $rules['dateTo'][] = 'after_or_equal:dateFrom';
        }

        $validated = Validator::make(
            ['status' => $status, 'dateFrom' => $dateFrom, 'dateTo' => $dateTo],
            $rules,
        )->validate();

        $this->status = $validated['status'];
        $this->dateFrom = $validated['dateFrom'] ?? '';
        $this->dateTo = $validated['dateTo'] ?? '';
        $this->resetPage();
        unset($this->orders);
    }

    public function clearFilters(): void
    {
        $this->resetValidation();
        $this->search = '';
        $this->status = '';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->resetPage();
        unset($this->orders);
    }

    public function deleteOrder(string $orderId, DeleteOrderService $service): void
    {
        $orderId = $this->validatedOrderId($orderId);
        $actor = $this->admin();
        $order = Order::query()->whereKey($orderId)->firstOrFail();
        $this->authorizeForUser($actor, 'delete', $order);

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

        unset($this->orders, $this->statistics);
        $this->dispatch('toast', type: 'success', title: 'تم الحذف', message: __('orders.deleted'));
    }

    public function restoreOrder(string $orderId, RestoreOrderService $service): void
    {
        $orderId = $this->validatedOrderId($orderId);
        $actor = $this->admin();
        $order = Order::onlyTrashed()->whereKey($orderId)->firstOrFail();
        $this->authorizeForUser($actor, 'restore', $order);

        $service->handle($order, $actor);

        unset($this->orders, $this->statistics);
        $this->dispatch('toast', type: 'success', title: 'تمت الاستعادة', message: __('orders.restored'));
    }

    public function forceDeleteOrder(string $orderId, ForceDeleteOrderService $service): void
    {
        $orderId = $this->validatedOrderId($orderId);
        $actor = $this->admin();
        $order = Order::onlyTrashed()->whereKey($orderId)->firstOrFail();
        $this->authorizeForUser($actor, 'forceDelete', $order);

        try {
            $service->handle($order, $actor);
        } catch (ValidationException $exception) {
            $this->dispatch(
                'toast',
                type: 'error',
                title: 'تعذر الحذف النهائي',
                message: $this->validationMessage($exception),
            );

            throw $exception;
        }

        unset($this->orders, $this->statistics);
        $this->dispatch('toast', type: 'success', title: 'تم الحذف النهائي', message: __('orders.permanently_deleted'));
    }

    /**
     * @return LengthAwarePaginator<int, Order>
     */
    #[Computed]
    public function orders(): LengthAwarePaginator
    {
        $validStatuses = array_column(OrderStatus::cases(), 'value');

        return app(ListOrdersService::class)->handle(
            search: trim($this->search),
            status: in_array($this->status, $validStatuses, true) ? $this->status : '',
            dateFrom: $this->dateFrom !== '' && $this->isValidDate($this->dateFrom) ? $this->dateFrom : null,
            dateTo: $this->dateTo !== '' && $this->isValidDate($this->dateTo) ? $this->dateTo : null,
            trashed: $this->tab === 'deleted',
        );
    }

    /**
     * @return array{total: int, pending: int, paid: int, cancelled: int}
     */
    #[Computed]
    public function statistics(): array
    {
        $counts = Order::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as pending', [OrderStatus::Pending->value])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as paid', [OrderStatus::Paid->value])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as cancelled', [OrderStatus::Cancelled->value])
            ->first()
            ?->getAttributes() ?? [];

        return [
            'total' => (int) ($counts['total'] ?? 0),
            'pending' => (int) ($counts['pending'] ?? 0),
            'paid' => (int) ($counts['paid'] ?? 0),
            'cancelled' => (int) ($counts['cancelled'] ?? 0),
        ];
    }

    public function render(): View
    {
        return view('livewire.dashboard.orders.index');
    }

    private function admin(): User
    {
        $user = Auth::guard('admin')->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }

    private function validatedOrderId(string $orderId): string
    {
        return Validator::make(
            ['orderId' => $orderId],
            ['orderId' => ['required', 'ulid']],
        )->validate()['orderId'];
    }

    private function sanitizeUrlFilters(): void
    {
        $validStatuses = array_column(OrderStatus::cases(), 'value');

        if (! in_array($this->status, $validStatuses, true)) {
            $this->status = '';
        }

        if (! $this->isValidDate($this->dateFrom)) {
            $this->dateFrom = '';
        }

        if (! $this->isValidDate($this->dateTo)) {
            $this->dateTo = '';
        }

        if ($this->dateFrom !== '' && $this->dateTo !== '' && $this->dateTo < $this->dateFrom) {
            $this->dateFrom = '';
            $this->dateTo = '';
        }
    }

    private function isValidDate(string $value): bool
    {
        if ($value === '') {
            return true;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private function validationMessage(ValidationException $exception): string
    {
        return (string) (collect($exception->errors())->flatten()->first() ?? 'تعذر تنفيذ الإجراء.');
    }
}
