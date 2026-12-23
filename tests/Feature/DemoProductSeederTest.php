<?php

use App\Enums\UserRole;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DemoProductSeeder;

it('creates exactly ten image-free USD demo products and safely ignores reruns', function () {
    $admin = User::factory()->admin()->create();

    app(DemoProductSeeder::class)->run();
    app(DemoProductSeeder::class)->run();

    $products = Product::query()->where('slug', 'like', 'demo-%')->get();

    expect($products)->toHaveCount(10)
        ->and($products->every(fn (Product $product): bool => $product->currency === 'USD'))->toBeTrue()
        ->and($products->every(fn (Product $product): bool => $product->image === null))->toBeTrue()
        ->and($products->every(fn (Product $product): bool => $product->created_by === $admin->id))->toBeTrue()
        ->and($products->every(fn (Product $product): bool => preg_match('/\p{Arabic}/u', $product->name) === 1))->toBeTrue()
        ->and($products->every(fn (Product $product): bool => preg_match('/\p{Arabic}/u', $product->description) === 1))->toBeTrue();

    $this->assertDatabaseCount('products', 10);
});

it('requires an existing administrator before creating demo products', function () {
    User::factory()->create(['role' => UserRole::Customer]);

    expect(fn () => app(DemoProductSeeder::class)->run())->toThrow(RuntimeException::class);

    $this->assertDatabaseCount('products', 0);
});
