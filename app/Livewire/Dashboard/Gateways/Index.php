<?php

namespace App\Livewire\Dashboard\Gateways;

use App\Data\Payments\GatewayAdminSummary;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\Dashboard\Payments\ListPaymentGatewaysService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * @property-read LengthAwarePaginator<int, GatewayAdminSummary> $gateways
 */
class Index extends Component
{
    use WithPagination;

    public function mount(): void
    {
        $this->authorizeForUser($this->admin(), 'viewAny', PaymentGateway::class);
    }

    #[On('gateway-changed')]
    public function refreshGateways(): void
    {
        unset($this->data, $this->gateways, $this->statistics);
    }

    /**
     * @return array{
     *     gateways: LengthAwarePaginator<int, GatewayAdminSummary>,
     *     statistics: array{total: int, active: int, ready: int, attempts: int}
     * }
     */
    #[Computed]
    public function data(): array
    {
        return app(ListPaymentGatewaysService::class)->handle();
    }

    /**
     * @return LengthAwarePaginator<int, GatewayAdminSummary>
     */
    #[Computed]
    public function gateways(): LengthAwarePaginator
    {
        return $this->data['gateways'];
    }

    /**
     * @return array{total: int, active: int, ready: int, attempts: int}
     */
    #[Computed]
    public function statistics(): array
    {
        return $this->data['statistics'];
    }

    public function render(): View
    {
        return view('livewire.dashboard.gateways.index');
    }

    private function admin(): User
    {
        $user = Auth::guard('admin')->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }
}
