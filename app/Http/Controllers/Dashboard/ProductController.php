<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class ProductController extends Controller
{
    public function index(): View
    {
        Gate::forUser($this->admin())->authorize('viewAny', Product::class);

        return view('dashboard.products.index');
    }

    public function create(): View
    {
        Gate::forUser($this->admin())->authorize('create', Product::class);

        return view('dashboard.products.create');
    }

    public function show(string $product): View
    {
        $admin = $this->admin();
        $product = Product::withTrashed()->where('created_by', $admin->getKey())->with('creator:id,name,deleted_at')->findOrFail($product);
        Gate::forUser($admin)->authorize('view', $product);

        return view('dashboard.products.show', compact('product'));
    }

    public function edit(string $product): View
    {
        $admin = $this->admin();
        $product = Product::query()->where('created_by', $admin->getKey())->findOrFail($product);
        Gate::forUser($admin)->authorize('update', $product);

        return view('dashboard.products.edit', compact('product'));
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
