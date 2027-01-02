<?php

namespace App\Livewire\Dashboard\Refunds;

use App\Enums\RefundStatus;
use App\Models\PaymentGateway;
use App\Models\Refund;
use App\Models\User;
use App\Services\Dashboard\Refunds\DeleteRefundService;
use App\Services\Dashboard\Refunds\ForceDeleteRefundService;
use App\Services\Dashboard\Refunds\ListRefundsService;
use App\Services\Dashboard\Refunds\RestoreRefundService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * @property-read LengthAwarePaginator<int, Refund> $refunds
 * @property-read Collection<int, PaymentGateway> $gateways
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

    #[Url(as: 'tab', except: 'active')]
    public string $tab = 'active';

    public function mount(): void
    {
        $this->authorizeForUser($this->admin(), 'viewAny', Refund::class);

        if (! in_array($this->tab, ['active', 'deleted'], true)) {
            $this->tab = 'active';
        }

        $this->sanitizeUrlFilters();
    }

    public function updatedSearch(): void
    {
        $this->validateOnly('search', ['search' => ['nullable', 'string', 'max:255']]);
        $this->resetPage();
        $this->invalidateData();
    }

    public function updatedTab(): void
    {
        if (! in_array($this->tab, ['active', 'deleted'], true)) {
            $this->tab = 'active';
        }

        $this->resetPage();
        $this->invalidateData();
    }

    public function applyFilters(string $status, string $gateway, string $dateFrom, string $dateTo): void
    {
        $dateFrom = trim($dateFrom);
        $dateTo = trim($dateTo);

        $rules = [
            'status' => ['present', 'string', Rule::in(['', ...array_column(RefundStatus::cases(), 'value')])],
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
        $this->invalidateData();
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
        $this->invalidateData();
    }

    public function deleteRefund(string $refundId, DeleteRefundService $service): void
    {
        $refundId = $this->validatedRefundId($refundId);
        $actor = $this->admin();
        $refund = Refund::query()->whereKey($refundId)->firstOrFail();
        $this->authorizeForUser($actor, 'delete', $refund);

        try {
            $service->handle($refund, $actor);
        } catch (ValidationException $exception) {
            $this->dispatch('toast', type: 'error', title: 'تعذر الحذف', message: $this->validationMessage($exception));

            throw $exception;
        }

        $this->invalidateData();
        $this->dispatch('toast', type: 'success', title: 'تم الحذف', message: __('payments.refund_deleted'));
    }

    public function restoreRefund(string $refundId, RestoreRefundService $service): void
    {
        $refundId = $this->validatedRefundId($refundId);
        $actor = $this->admin();
        $refund = Refund::onlyTrashed()->whereKey($refundId)->firstOrFail();
        $this->authorizeForUser($actor, 'restore', $refund);

        try {
            $service->handle($refund, $actor);
        } catch (ValidationException $exception) {
            $this->dispatch('toast', type: 'error', title: 'تعذرت الاستعادة', message: $this->validationMessage($exception));

            throw $exception;
        }

        $this->invalidateData();
        $this->dispatch('toast', type: 'success', title: 'تمت الاستعادة', message: __('payments.refund_restored'));
    }

    public function forceDeleteRefund(string $refundId, ForceDeleteRefundService $service): void
    {
        $refundId = $this->validatedRefundId($refundId);
        $actor = $this->admin();
        $refund = Refund::onlyTrashed()->whereKey($refundId)->firstOrFail();
        $this->authorizeForUser($actor, 'forceDelete', $refund);

        try {
            $service->handle($refund, $actor);
        } catch (ValidationException $exception) {
            $this->dispatch('toast', type: 'error', title: 'تعذر الحذف النهائي', message: $this->validationMessage($exception));

            throw $exception;
        }

        $this->invalidateData();
        $this->dispatch('toast', type: 'success', title: 'تم الحذف النهائي', message: __('payments.refund_permanently_deleted'));
    }

    /**
     * @return array{
     *     refunds: LengthAwarePaginator<int, Refund>,
     *     filters: array{search: string, status: string, gateway: string, dateFrom: string, dateTo: string},
     *     gateways: Collection<int, PaymentGateway>,
     *     statistics: array{total: int, processing: int, succeeded: int, failed: int}
     * }
     */
    #[Computed]
    public function data(): array
    {
        return app(ListRefundsService::class)->handle(
            status: $this->status,
            search: trim($this->search),
            gatewayId: $this->gateway,
            dateFrom: $this->dateFrom !== '' ? $this->dateFrom : null,
            dateTo: $this->dateTo !== '' ? $this->dateTo : null,
            trashed: $this->tab === 'deleted',
        );
    }

    /**
     * @return LengthAwarePaginator<int, Refund>
     */
    #[Computed]
    public function refunds(): LengthAwarePaginator
    {
        return $this->data['refunds'];
    }

    /**
     * @return Collection<int, PaymentGateway>
     */
    #[Computed]
    public function gateways(): Collection
    {
        return $this->data['gateways'];
    }

    /**
     * @return array{total: int, processing: int, succeeded: int, failed: int}
     */
    #[Computed]
    public function statistics(): array
    {
        return $this->data['statistics'];
    }

    public function render(): View
    {
        return view('livewire.dashboard.refunds.index');
    }

    private function admin(): User
    {
        $user = Auth::guard('admin')->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }

    private function validatedRefundId(string $refundId): string
    {
        return Validator::make(
            ['refundId' => $refundId],
            ['refundId' => ['required', 'ulid']],
        )->validate()['refundId'];
    }

    private function sanitizeUrlFilters(): void
    {
        $validStatuses = array_column(RefundStatus::cases(), 'value');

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

    private function invalidateData(): void
    {
        unset($this->data, $this->refunds, $this->gateways, $this->statistics);
    }

    private function validationMessage(ValidationException $exception): string
    {
        return (string) (collect($exception->errors())->flatten()->first() ?? 'تعذر تنفيذ الإجراء.');
    }
}
