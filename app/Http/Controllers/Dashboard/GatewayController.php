<?php

namespace App\Http\Controllers\Dashboard;

use App\Exceptions\PaymentGatewayConfigurationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\ListPaymentGatewaysRequest;
use App\Http\Requests\Payments\TogglePaymentGatewayRequest;
use App\Models\PaymentGateway;
use App\Services\Dashboard\Payments\TogglePaymentGatewayService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class GatewayController extends Controller
{
    public function index(ListPaymentGatewaysRequest $request): View
    {
        return view('dashboard.gateways.index');
    }

    public function edit(PaymentGateway $gateway): View
    {
        Gate::forUser(auth('admin')->user())->authorize('update', $gateway);

        return view('dashboard.gateways.edit', [
            'gateway' => $gateway,
        ]);
    }

    public function toggle(TogglePaymentGatewayRequest $request, PaymentGateway $gateway, TogglePaymentGatewayService $service): RedirectResponse
    {
        try {
            $message = $service->handle($gateway, $request->boolean('active'));
        } catch (PaymentGatewayConfigurationException $exception) {
            return back()->withErrors($exception->getMessage());
        }

        return back()->with('success', $message);
    }
}
