<?php

use App\Livewire\Dashboard\Products\Index as ProductIndex;
use App\Livewire\Dashboard\Users\Index as UserIndex;
use App\Models\Product;
use App\Models\User;
use Livewire\Livewire;

it('renders complete neutral header borders for users and products tables', function () {
    $admin = User::factory()->admin()->create();
    Product::factory()->for($admin, 'creator')->create();

    $usersHtml = Livewire::actingAs($admin, 'admin')->test(UserIndex::class)->html();
    $productsHtml = Livewire::actingAs($admin, 'admin')->test(ProductIndex::class)->html();

    expect($usersHtml)->toContain('border-y border-border first:border-s last:border-e')
        ->and($productsHtml)->toContain('border-y-2 border-border first:border-s-2 last:border-e-2')
        ->and($usersHtml)->not->toContain('thead class="rounded-xl border border-border bg-primary')
        ->and($productsHtml)->not->toContain('thead class="bg-primary');
});
