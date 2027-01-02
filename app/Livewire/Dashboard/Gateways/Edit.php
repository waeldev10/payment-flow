<?php

namespace App\Livewire\Dashboard\Gateways;

use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\Dashboard\Payments\UpdatePaymentGatewayService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

class Edit extends Component
{
    #[Locked]
    public string $gatewayId = '';

    public string $name = '';

    /**
     * @var list<string>
     */
    public array $supported_currencies = [];

    public function mount(PaymentGateway $gateway): void
    {
        $this->authorizeForUser($this->admin(), 'update', $gateway);

        $this->gatewayId = $gateway->getKey();
        $this->name = $gateway->name;

        $configured = $this->configuredCurrencies();
        $current = is_array($gateway->supported_currencies) ? $gateway->supported_currencies : [];

        $this->supported_currencies = array_values(array_intersect($configured, $current));
    }

    public function save(UpdatePaymentGatewayService $service): void
    {
        $gateway = PaymentGateway::query()->findOrFail($this->gatewayId);
        $actor = $this->admin();

        $this->authorizeForUser($actor, 'update', $gateway);

        $this->name = trim($this->name);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'supported_currencies' => ['required', 'array', 'min:1'],
            'supported_currencies.*' => ['required', 'string', 'distinct', Rule::in($this->configuredCurrencies())],
        ]);

        try {
            $service->handle(
                gateway: $gateway,
                actor: $actor,
                data: [
                    'name' => $validated['name'],
                    'supported_currencies' => array_values($validated['supported_currencies']),
                ],
            );
        } catch (ValidationException $exception) {
            $this->dispatch('toast', type: 'error', title: 'تعذر الحفظ', message: $exception->getMessage());

            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            $this->dispatch('toast', type: 'error', title: 'تعذر الحفظ', message: 'حدث خطأ أثناء حفظ بيانات البوابة. حاول مرة أخرى.');

            return;
        }

        session()->flash('toast', [
            'type' => 'success',
            'title' => 'تم الحفظ',
            'message' => __('payments.gateway_updated'),
        ]);

        $this->redirect(route('dashboard.gateways.index'), navigate: true);
    }

    #[Computed]
    public function gateway(): PaymentGateway
    {
        return PaymentGateway::query()->findOrFail($this->gatewayId);
    }

    public function render(): View
    {
        return view('livewire.dashboard.gateways.edit', [
            'currencyOptions' => $this->configuredCurrencies(),
        ]);
    }

    /**
     * @return list<string>
     */
    private function configuredCurrencies(): array
    {
        $configured = config('payment.supported_currencies', []);

        if (! is_array($configured)) {
            return [];
        }

        return array_values(array_filter(
            $configured,
            fn ($currency): bool => is_string($currency) && $currency !== '',
        ));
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
