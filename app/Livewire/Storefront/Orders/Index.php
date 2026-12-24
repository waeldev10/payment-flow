<?php

namespace App\Livewire\Storefront\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\ListOrdersService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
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

    #[Locked]
    public int $visibleOrdersCount = 10;

    public function mount(): void
    {
        if (! in_array($this->status, ['', ...array_column(OrderStatus::cases(), 'value')], true)) {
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

    public function updatedSearch(): void
    {
        $this->validateOnly('search', ['search' => ['nullable', 'string', 'max:255']]);
        $this->resetOrdersPagination();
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
        $this->resetOrdersPagination();
        unset($this->orders);
    }

    public function clearFilters(): void
    {
        $this->resetValidation();
        $this->search = '';
        $this->status = '';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->resetOrdersPagination();
        unset($this->orders);
    }

    public function loadMore(): void
    {
        if (! $this->orders->hasMorePages()) {
            return;
        }

        $this->visibleOrdersCount += 10;
        $this->resetPage();
        unset($this->orders);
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
            perPage: $this->visibleOrdersCount,
            customer: $this->customer(),
        );
    }

    public function render(): View
    {
        return view('livewire.storefront.orders.index');
    }

    private function customer(): User
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }

    private function isValidDate(string $value): bool
    {
        if ($value === '') {
            return true;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private function resetOrdersPagination(): void
    {
        $this->visibleOrdersCount = 10;
        $this->resetPage();
    }
}
