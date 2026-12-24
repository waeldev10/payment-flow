<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\ShowOrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class OrderController extends Controller
{
    public function index(): View
    {
        Gate::forUser($this->admin())->authorize('viewAny', Order::class);

        return view('dashboard.orders.index');
    }

    public function show(string $order, ShowOrderService $showOrderService): View
    {
        return view('dashboard.orders.show', $showOrderService->forAdmin($order, $this->admin()));
    }

    private function admin(): User
    {
        $user = Auth::guard('admin')->user();

        abort_unless($user instanceof User, 401);

        return $user;
    }
}
