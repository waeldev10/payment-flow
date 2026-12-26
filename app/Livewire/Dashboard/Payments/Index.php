<?php

namespace App\Livewire\Dashboard\Payments;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\Dashboard\Payments\ListPaymentsService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * @property-read LengthAwarePaginator<int, Payment> $payments
 */
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'status', except: '')]
    public string $status = '';

    #[Url(as: 'gateway', except: '')]
    public string $gateway = '';

    #[Url(as: 'from', except: '')]
    public string $dateFrom = '';

    #[Url(as: 'to', except: '')]
    public string $dateTo = '';

    public function mount(): void
    {
        $this->authorizeForUser($this->admin(), 'viewAny', Payment::class);
        $this->sanitizeUrlFilters();
    }

    public function updatedSearch(): void
    {
        $this->validateOnly('search', ['search' => ['nullable', 'string', 'max:255']]);
        $this->resetPage();
        unset($this->payments);
    }

    public function applyFilters(string $status, string $gateway, string $dateFrom, string $dateTo): void
    {
        $dateFrom = trim($dateFrom);
        $dateTo = trim($dateTo);

        $rules = [
            'status' => ['present', 'string', Rule::in(['', ...array_column(PaymentStatus::cases(), 'value')])],
            'gateway' => ['nullable', 'string', Rule::exists('payment_gateways', 'id')],
            'dateFrom' => ['nullable', 'date_format:Y-m-d'],
            'dateTo' => ['nullable', 'date_format:Y-m-d'],
        ];

        if ($dateFrom !== '') {
            $rules['dateTo'][] = 'after_or_equal:dateFrom';
        }

        $validated = Validator::make([
            'status' => $status,
            'gateway' => $gateway === '' ? null : $gateway,
            'dateFrom' => $dateFrom === '' ? null : $dateFrom,
            'dateTo' => $dateTo === '' ? null : $dateTo,
        ], $rules)->validate();

        $this->status = $validated['status'];
        $this->gateway = $validated['gateway'] ?? '';
        $this->dateFrom = $validated['dateFrom'] ?? '';
        $this->dateTo = $validated['dateTo'] ?? '';
        $this->resetPage();
        unset($this->payments);
    }

    public function clearFilters(): void
    {
        $this->resetValidation();
        $this->search = '';
        $this->status = '';
        $this->gateway = '';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->resetPage();
        unset($this->payments);
    }

    /**
     * @return LengthAwarePaginator<int, Payment>
     */
    #[Computed]
    public function payments(): LengthAwarePaginator
    {
        $validStatuses = array_column(PaymentStatus::cases(), 'value');

        return app(ListPaymentsService::class)->handle(
            status: in_array($this->status, $validStatuses, true) ? $this->status : '',
            search: trim($this->search),
            gatewayId: $this->gateway,
            dateFrom: $this->dateFrom !== '' && $this->isValidDate($this->dateFrom) ? $this->dateFrom : null,
            dateTo: $this->dateTo !== '' && $this->isValidDate($this->dateTo) ? $this->dateTo : null,
        )['payments'];
    }

    /**
     * @return array{total: int, processing: int, succeeded: int, failed: int}
     */
    #[Computed]
    public function statistics(): array
    {
        return app(ListPaymentsService::class)->statistics();
    }

    /**
     * @return Collection<int, PaymentGateway>
     */
    #[Computed]
    public function gateways(): Collection
    {
        return PaymentGateway::withTrashed()->orderBy('name')->get(['id', 'name', 'code']);
    }

    public function render(): View
    {
        return view('livewire.dashboard.payments.index');
    }

    private function admin(): User
    {
        $user = Auth::guard('admin')->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }

    private function sanitizeUrlFilters(): void
    {
        $validStatuses = array_column(PaymentStatus::cases(), 'value');

        if (! in_array($this->status, $validStatuses, true)) {
            $this->status = '';
        }

        if ($this->gateway !== '' && ! PaymentGateway::withTrashed()->whereKey($this->gateway)->exists()) {
            $this->gateway = '';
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
}
