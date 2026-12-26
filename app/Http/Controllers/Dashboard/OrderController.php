<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\Orders\AdminOrderRequest;
use App\Services\Orders\ShowOrderService;
use Illuminate\Contracts\View\View;

class OrderController extends Controller
{
    public function index(AdminOrderRequest $request): View
    {
        return view('dashboard.orders.index');
    }

    public function show(AdminOrderRequest $request, string $order, ShowOrderService $showOrderService): View
    {
        return view('dashboard.orders.show', $showOrderService->forAdmin($order, $request->admin()));
    }
}
