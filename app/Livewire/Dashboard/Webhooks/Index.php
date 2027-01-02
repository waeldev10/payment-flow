<?php

namespace App\Livewire\Dashboard\Webhooks;

use App\Enums\WebhookEventStatus;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Dashboard\Payments\DeleteWebhookEventService;
use App\Services\Dashboard\Payments\ForceDeleteWebhookEventService;
use App\Services\Dashboard\Payments\ListWebhookEventsService;
use App\Services\Dashboard\Payments\RestoreWebhookEventService;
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
 * @property-read LengthAwarePaginator<int, WebhookEvent> $events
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

    #[Url(as: 'event_type', except: '')]
    public string $eventType = '';

    #[Url(as: 'tab', except: 'active')]
    public string $tab = 'active';

    public function mount(): void
    {
        $this->authorizeForUser($this->admin(), 'viewAny', WebhookEvent::class);

        if (! in_array($this->tab, ['active', 'deleted'], true)) {
            $this->tab = 'active';
        }

        $this->sanitizeUrlFilters();
    }

    public function updatedSearch(): void
    {
        $this->validateOnly('search', ['search' => ['nullable', 'string', 'max:255']]);
        $this->resetPage();
        unset($this->events, $this->data);
    }

    public function updatedTab(): void
    {
        if (! in_array($this->tab, ['active', 'deleted'], true)) {
            $this->tab = 'active';
        }

        $this->resetPage();
        unset($this->events, $this->data);
    }

    public function applyFilters(string $status, string $gateway, string $eventType): void
    {
        $validated = Validator::make(
            [
                'status' => $status,
                'gateway' => $gateway === '' ? null : $gateway,
                'event_type' => $eventType,
            ],
            [
                'status' => ['present', 'string', Rule::enum(WebhookEventStatus::class)],
                'gateway' => ['nullable', 'string', Rule::exists('payment_gateways', 'id')],
                'event_type' => ['nullable', 'string', 'max:120'],
            ]
        )->validate();

        $this->status = $validated['status'] ?? '';
        $this->gateway = $validated['gateway'] ?? '';
        $this->eventType = $validated['event_type'] ?? '';
        $this->resetPage();
        unset($this->events, $this->data);
    }

    public function clearFilters(): void
    {
        $this->resetValidation();
        $this->search = '';
        $this->status = '';
        $this->gateway = '';
        $this->eventType = '';
        $this->resetPage();
        unset($this->events, $this->data);
    }

    public function deleteEvent(string $eventId, DeleteWebhookEventService $service): void
    {
        $eventId = $this->validatedEventId($eventId);
        $actor = $this->admin();
        $event = WebhookEvent::query()->whereKey($eventId)->firstOrFail();
        $this->authorizeForUser($actor, 'delete', $event);

        try {
            $service->handle($event, $actor);
        } catch (ValidationException $exception) {
            $this->dispatch('toast', type: 'error', title: 'تعذر الحذف', message: $this->validationMessage($exception));

            throw $exception;
        }

        unset($this->events, $this->data);
        $this->dispatch('toast', type: 'success', title: 'تم الحذف', message: __('payments.webhook_deleted'));
    }

    public function restoreEvent(string $eventId, RestoreWebhookEventService $service): void
    {
        $eventId = $this->validatedEventId($eventId);
        $actor = $this->admin();
        $event = WebhookEvent::onlyTrashed()->whereKey($eventId)->firstOrFail();
        $this->authorizeForUser($actor, 'restore', $event);

        try {
            $service->handle($event, $actor);
        } catch (ValidationException $exception) {
            $this->dispatch('toast', type: 'error', title: 'تعذرت الاستعادة', message: $this->validationMessage($exception));

            throw $exception;
        }

        unset($this->events, $this->data);
        $this->dispatch('toast', type: 'success', title: 'تمت الاستعادة', message: __('payments.webhook_restored'));
    }

    public function forceDeleteEvent(string $eventId, ForceDeleteWebhookEventService $service): void
    {
        $eventId = $this->validatedEventId($eventId);
        $actor = $this->admin();
        $event = WebhookEvent::onlyTrashed()->whereKey($eventId)->firstOrFail();
        $this->authorizeForUser($actor, 'forceDelete', $event);

        try {
            $service->handle($event, $actor);
        } catch (ValidationException $exception) {
            $this->dispatch('toast', type: 'error', title: 'تعذر الحذف النهائي', message: $this->validationMessage($exception));

            throw $exception;
        }

        unset($this->events, $this->data);
        $this->dispatch('toast', type: 'success', title: 'تم الحذف النهائي', message: __('payments.webhook_permanently_deleted'));
    }

    /**
     * @return array{
     *     events: LengthAwarePaginator<int, WebhookEvent>,
     *     gateways: Collection<int, PaymentGateway>,
     *     filters: array{search: string, status: string, gateway: string, eventType: string},
     *     statistics: array{total: int, pending: int, processed: int, failed: int, ignored: int, retried: int}
     * }
     */
    #[Computed]
    public function data(): array
    {
        return app(ListWebhookEventsService::class)->handle(
            status: $this->status,
            gatewayId: $this->gateway,
            eventType: $this->eventType,
            search: trim($this->search),
            trashed: $this->tab === 'deleted',
        );
    }

    /**
     * @return LengthAwarePaginator<int, WebhookEvent>
     */
    #[Computed]
    public function events(): LengthAwarePaginator
    {
        return $this->data['events'];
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
     * @return array{total: int, pending: int, processed: int, failed: int, ignored: int, retried: int}
     */
    #[Computed]
    public function statistics(): array
    {
        return $this->data['statistics'];
    }

    public function render(): View
    {
        return view('livewire.dashboard.webhooks.index');
    }

    private function admin(): User
    {
        $user = Auth::guard('admin')->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }

    private function validatedEventId(string $eventId): string
    {
        return Validator::make(
            ['eventId' => $eventId],
            ['eventId' => ['required', 'ulid']],
        )->validate()['eventId'];
    }

    private function sanitizeUrlFilters(): void
    {
        $validStatuses = array_column(WebhookEventStatus::cases(), 'value');

        if (! in_array($this->status, $validStatuses, true)) {
            $this->status = '';
        }

        if ($this->gateway !== '' && ! PaymentGateway::withTrashed()->whereKey($this->gateway)->exists()) {
            $this->gateway = '';
        }

        if (mb_strlen($this->eventType) > 120) {
            $this->eventType = '';
        }
    }

    private function validationMessage(ValidationException $exception): string
    {
        return (string) (collect($exception->errors())->flatten()->first() ?? 'تعذر تنفيذ الإجراء.');
    }
}
