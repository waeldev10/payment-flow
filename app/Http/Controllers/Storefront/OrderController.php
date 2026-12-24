<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Orders\ShowOrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

class OrderController extends Controller
{
    public function index(): View
    {
        return view('orders.index');
    }

    public function show(string $order, ShowOrderService $showOrderService): View
    {
        return view('orders.show', $showOrderService->forCustomer($order, $this->customer()));
    }

    private function customer(): User
    {
        $user = Auth::guard('web')->user();

        abort_unless($user instanceof User, 401);

        return $user;
    }
}
