<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\InitiateStorefrontPaymentRequest;
use App\Services\Orders\HandlePaymentReturnService;
use App\Services\Orders\ShowOrderService;
use App\Services\Payments\PaymentToast;
use App\Services\Payments\StartStorefrontPaymentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class OrderController extends Controller
{
    public function index(): View
    {
        return view('orders.index');
    }

    public function show(InitiateStorefrontPaymentRequest $request, string $order, ShowOrderService $showOrderService): View
    {
        return view('orders.show', $showOrderService->forCustomer($order, $request->customer()));
    }

    public function pay(InitiateStorefrontPaymentRequest $request, string $order, StartStorefrontPaymentService $service): RedirectResponse
    {
        return $service->handle($order, $request->customer());
    }

    public function paymentReturn(InitiateStorefrontPaymentRequest $request, string $order, HandlePaymentReturnService $service, PaymentToast $toast): RedirectResponse
    {
        $data = $service->handle($order, $request->customer(), (string) $request->query('result', 'returned'));

        $flash = [
            'payment_outcome' => $data['outcome'],
            'toast' => $toast->outcome($data['outcome']),
        ];

        if ($data['outcome'] === 'cancelled') {
            $flash['payment_cancelled'] = true;
        }

        if ($data['outcome'] === 'processing') {
            $flash['payment_pending'] = true;
        }

        return redirect()->route('orders.show', $order)->with($flash);
    }
}
