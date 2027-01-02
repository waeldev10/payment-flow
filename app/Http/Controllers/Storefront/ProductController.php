<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\StoreOrderRequest;
use App\Models\Product;
use App\Models\User;
use App\Services\Orders\CreateOrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function index(): View
    {
        return view('products.index');
    }

    public function show(string $product): View
    {
        $product = Product::query()
            ->where('is_active', true)
            ->where('slug', $product)
            ->firstOrFail();

        return view('products.show', compact('product'));
    }

    public function storeOrder(StoreOrderRequest $request, string $product, CreateOrderService $service): RedirectResponse
    {
        $customer = Auth::guard('web')->user();

        abort_unless($customer instanceof User, 401);

        $product = Product::query()
            ->where('is_active', true)
            ->where('slug', $product)
            ->firstOrFail();

        try {
            $order = $service->handle(
                $customer,
                $product->getKey(),
                (int) $request->validated('quantity'),
                $request->validated('submission_key'),
            );
        } catch (ValidationException $exception) {
            session()->flash('toast', [
                'type' => 'error',
                'title' => __('orders.create_failed_title'),
                'message' => (string) (collect($exception->errors())->flatten()->first() ?? __('orders.product_unavailable')),
            ]);

            throw $exception;
        }

        return redirect()->route('orders.show', $order)->with('toast', [
            'type' => 'success',
            'title' => __('orders.created_toast_title'),
            'message' => __('orders.created_toast_message'),
        ]);
    }
}
