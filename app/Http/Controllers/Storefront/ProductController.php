<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Contracts\View\View;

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
}
