<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\ListPaymentsRequest;
use App\Http\Requests\Payments\ShowPaymentRequest;
use App\Models\Payment;
use App\Services\Dashboard\Payments\ShowPaymentService;
use Illuminate\Contracts\View\View;

class PaymentController extends Controller
{
    public function index(ListPaymentsRequest $request): View
    {
        return view('dashboard.payments.index');
    }

    public function show(ShowPaymentRequest $request, Payment $payment, ShowPaymentService $service): View
    {
        return view('dashboard.payments.show', $service->handle($payment, $request->admin()));
    }
}
