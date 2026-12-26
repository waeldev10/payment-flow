<?php

namespace App\Livewire\Dashboard\Gateways;

use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\Dashboard\Payments\DeletePaymentGatewayService;
use App\Services\Dashboard\Payments\TogglePaymentGatewayService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Toggle extends Component
{
    public string $gatewayId = '';

    public bool $isActive = false;

    public string $gatewayName = '';

    public bool $canDelete = false;

    public bool $busy = false;

    public function mount(): void
    {
        $gateway = $this->gateway();
        $this->authorizeForUser($this->admin(), 'update', $gateway);
        $this->gatewayName = $gateway->name;
    }

    public function toggle(): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;

        try {
            $message = app(TogglePaymentGatewayService::class)->handle($this->gateway(), ! $this->isActive);
            $this->isActive = ! $this->isActive;

            $this->dispatch(
                'toast',
                type: 'success',
                title: 'تم تحديث الحالة',
                message: $message,
            );
        } catch (\Throwable $exception) {
            report($exception);

            $this->dispatch(
                'toast',
                type: 'error',
                title: 'تعذر تحديث الحالة',
                message: 'حدث خطأ أثناء تحديث حالة البوابة. حاول مرة أخرى.',
            );
        } finally {
            $this->busy = false;
        }
    }

    public function deleteGateway(DeletePaymentGatewayService $service): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $gateway = $this->gateway();
        $actor = $this->admin();

        $this->authorizeForUser($actor, 'delete', $gateway);

        try {
            $service->handle($gateway, $actor);

            $this->dispatch(
                'toast',
                type: 'success',
                title: 'تم النقل إلى المحذوفات',
                message: __('payments.gateway_deleted'),
            );
            $this->dispatch('gateway-changed');
        } catch (ValidationException $exception) {
            $this->dispatch(
                'toast',
                type: 'error',
                title: 'تعذر الحذف',
                message: $exception->getMessage(),
            );
        } catch (\Throwable $exception) {
            report($exception);

            $this->dispatch(
                'toast',
                type: 'error',
                title: 'تعذر الحذف',
                message: 'حدث خطأ أثناء حذف البوابة. حاول مرة أخرى.',
            );
        } finally {
            $this->busy = false;
        }
    }

    public function gateway(): PaymentGateway
    {
        return PaymentGateway::query()->whereKey($this->gatewayId)->firstOrFail();
    }

    public function render(): View
    {
        return view('livewire.dashboard.gateways.toggle');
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
