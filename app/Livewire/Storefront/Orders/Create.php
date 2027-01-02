<?php

namespace App\Livewire\Storefront\Orders;

use App\Http\Requests\Storefront\StoreOrderRequest;
use App\Models\Product;
use App\Models\User;
use App\Services\Orders\CreateOrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Create extends Component
{
    #[Locked]
    public string $productId;

    #[Locked]
    public string $submissionKey;

    public int|string $quantity = 1;

    public function mount(Product $product): void
    {
        $this->productId = (string) $product->getKey();
        $this->submissionKey = (string) Str::ulid();
    }

    public function create(CreateOrderService $service): void
    {
        $customer = Auth::guard('web')->user();

        if (! $customer instanceof User) {
            $this->dispatch('open-login-modal');

            return;
        }

        try {
            $validated = Validator::make(
                [
                    'quantity' => $this->quantity,
                    'submission_key' => $this->submissionKey,
                ],
                (new StoreOrderRequest)->rules(),
            )->validate();

            $order = $service->handle(
                $customer,
                $this->productId,
                (int) $validated['quantity'],
                (string) $validated['submission_key'],
            );
        } catch (ValidationException $exception) {
            $this->dispatch(
                'toast',
                type: 'error',
                title: __('orders.create_failed_title'),
                message: (string) (collect($exception->errors())->flatten()->first() ?? __('orders.product_unavailable')),
            );

            throw $exception;
        }

        session()->flash('toast', [
            'type' => 'success',
            'title' => __('orders.created_toast_title'),
            'message' => __('orders.created_toast_message'),
        ]);

        $this->redirectRoute('orders.show', ['order' => $order], navigate: true);
    }

    public function render(): View
    {
        $product = Product::query()->findOrFail($this->productId);

        return view('livewire.storefront.orders.create', compact('product'));
    }
}
