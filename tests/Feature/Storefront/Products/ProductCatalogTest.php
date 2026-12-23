<?php

use App\Livewire\Storefront\Products\Index;
use App\Models\Product;
use Livewire\Livewire;

it('shows only active non-deleted products in the public catalog', function () {
    Product::factory()->create(['name' => 'Public Product']);
    Product::factory()->inactive()->create(['name' => 'Inactive Product']);
    $deleted = Product::factory()->create(['name' => 'Deleted Product']);
    $deleted->delete();

    $this->get(route('products.index'))
        ->assertOk()
        ->assertSee('Public Product')
        ->assertDontSee('Inactive Product')
        ->assertDontSee('Deleted Product');
});

it('searches the public catalog and sorts results in all supported directions', function () {
    $older = Product::factory()->create(['name' => 'Price Older', 'price' => 1000, 'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)]);
    $newer = Product::factory()->create(['name' => 'Price Newer', 'price' => 5000, 'created_at' => now()->addDay(), 'updated_at' => now()->addDay()]);
    $middle = Product::factory()->create(['name' => 'Price Middle', 'price' => 3000, 'created_at' => now(), 'updated_at' => now()]);
    Product::factory()->create(['name' => 'Other Product', 'price' => 500]);

    $component = Livewire::test(Index::class)
        ->set('search', 'price');

    expect($component->instance()->products->pluck('id')->all())->toBe([$newer->id, $middle->id, $older->id]);

    $component->call('applyFilters', 'oldest');
    expect($component->instance()->products->first()->is($older))->toBeTrue();

    $component->call('applyFilters', 'price_asc');
    expect($component->instance()->products->pluck('price')->all())->toBe([1000, 3000, 5000]);

    $component->call('applyFilters', 'price_desc');
    expect($component->instance()->products->pluck('price')->all())->toBe([5000, 3000, 1000]);
});

it('applies sorting only after submission and resets pagination when search or sorting changes', function () {
    $products = Product::factory()->count(13)->create();

    $component = Livewire::test(Index::class)
        ->call('nextPage');

    expect($component->instance()->products->currentPage())->toBe(2);

    $component->call('applyFilters', 'price_asc')
        ->assertSet('sort', 'price_asc');

    expect($component->instance()->products->currentPage())->toBe(1)
        ->and($component->instance()->products->total())->toBe(13);

    $component->call('nextPage')
        ->set('search', $products->first()->name);

    expect($component->instance()->products->currentPage())->toBe(1)
        ->and($component->instance()->products->total())->toBe(1)
        ->and($component->instance()->products->first()->is($products->first()))->toBeTrue();
});

it('searches and sorts together and paginates filtered database results', function () {
    Product::factory()->count(13)->create(['name' => 'Matching Product']);
    Product::factory()->create(['name' => 'Unrelated Product']);

    $component = Livewire::test(Index::class)
        ->set('search', 'matching')
        ->call('applyFilters', 'oldest')
        ->assertSee('wire:click="loadMore"', false);

    expect($component->instance()->products->total())->toBe(13)
        ->and($component->instance()->products->perPage())->toBe(10)
        ->and($component->instance()->products->currentPage())->toBe(1);

    $component->call('nextPage');

    expect($component->instance()->products->currentPage())->toBe(2)
        ->and($component->instance()->products->count())->toBe(3);
});

it('loads ten more storefront products while retaining the active search and sort', function () {
    Product::factory()->count(23)->create(['name' => 'Matching Product']);
    Product::factory()->create(['name' => 'Unrelated Product']);

    $component = Livewire::test(Index::class)
        ->set('search', 'matching')
        ->call('applyFilters', 'oldest');

    expect($component->instance()->products->count())->toBe(10)
        ->and($component->instance()->products->total())->toBe(23)
        ->and($component->instance()->products->perPage())->toBe(10);

    $component->call('loadMore')
        ->assertSet('search', 'matching')
        ->assertSet('sort', 'oldest');

    expect($component->instance()->products->count())->toBe(20)
        ->and($component->instance()->products->perPage())->toBe(20)
        ->and($component->instance()->products->total())->toBe(23);

    $component->call('loadMore');

    expect($component->instance()->products->count())->toBe(23)
        ->and($component->instance()->products->hasMorePages())->toBeFalse();

    $component->assertDontSee('wire:click="loadMore"', false);
});

it('keeps grid and list switching in Alpine and exposes sorting as the only filter', function () {
    $component = Livewire::test(Index::class);

    expect(property_exists($component->instance(), 'displayMode'))->toBeFalse()
        ->and(property_exists($component->instance(), 'currency'))->toBeFalse()
        ->and($component->html())->toContain("displayMode: 'grid'")
        ->and($component->html())->toContain('x-model="pendingSort"')
        ->and($component->html())->not->toContain('pending.currency')
        ->and($component->html())->toContain("displayMode = 'grid'")
        ->and($component->html())->toContain("displayMode = 'list'");
});

it('keeps storefront search and view controls above the filter row and uses two list columns only on large screens', function () {
    Product::factory()->create(['name' => 'Responsive Product']);
    $html = Livewire::test(Index::class)->html();

    expect(strpos($html, 'id="storefront_product_search"'))->toBeLessThan(strpos($html, 'x-model="pendingSort"'))
        ->and(strpos($html, 'aria-label="طريقة عرض المنتجات"'))->toBeLessThan(strpos($html, 'x-model="pendingSort"'))
        ->and($html)->toContain('class="grid gap-3 lg:grid-cols-2"')
        ->and($html)->not->toContain('sm:grid-cols-2"');
});

it('shows product availability beside the name without changing the bordered card design', function () {
    Product::factory()->create(['name' => 'Available Item']);
    $html = Livewire::test(Index::class)->html();

    expect($html)->toContain('dir="rtl" class="flex min-w-0 items-start justify-between gap-2.5"')
        ->and($html)->toContain('متاح')
        ->and($html)->toContain('border border-border bg-surface')
        ->and($html)->not->toContain('shadow-');
});

it('restores keyed and styled product cards when public filters are cleared', function () {
    $product = Product::factory()->create(['name' => 'Visible Product']);

    Livewire::test(Index::class)
        ->set('search', 'missing')
        ->call('applyFilters', 'oldest')
        ->assertSet('sort', 'oldest')
        ->assertSee('لا توجد نتائج مطابقة')
        ->assertSee('wire:key="storefront-products-empty"', false)
        ->assertSee('border-dashed border-border bg-surface/60', false)
        ->call('clearFilters')
        ->assertSet('search', '')
        ->assertSet('sort', 'newest')
        ->assertSee('Visible Product')
        ->assertSee('wire:key="storefront-products-grid"', false)
        ->assertSee('wire:key="store-product-grid-'.$product->id.'"', false)
        ->assertSee('rounded-2xl border border-border bg-surface', false);
});

it('rejects unsupported storefront sort values', function () {
    Livewire::test(Index::class)
        ->call('applyFilters', 'unsupported')
        ->assertHasErrors(['sort']);
});

it('shows public product details and returns 404 for inactive or deleted products', function () {
    $active = Product::factory()->create(['slug' => 'available-product', 'name' => 'Available Product']);
    $inactive = Product::factory()->inactive()->create(['slug' => 'inactive-product']);
    $deleted = Product::factory()->create(['slug' => 'deleted-product']);
    $deleted->delete();

    $this->get(route('products.show', $active->slug))
        ->assertOk()
        ->assertSee('Available Product')
        ->assertSee($active->formattedPrice())
        ->assertSee('حالة التوفر')
        ->assertSee('الرابط المختصر')
        ->assertSee($active->slug)
        ->assertSee($active->created_at->locale('ar')->translatedFormat('j F Y'));

    $this->get(route('products.show', $inactive->slug))->assertNotFound();
    $this->get(route('products.show', $deleted->slug))->assertNotFound();
    $this->get(route('products.show', 'missing-product'))->assertNotFound();
});

it('shows only the latest four active products on the homepage', function () {
    foreach (range(1, 6) as $index) {
        Product::factory()->create([
            'name' => "Product {$index}",
            'created_at' => now()->subDays(7 - $index),
            'updated_at' => now()->subDays(7 - $index),
        ]);
    }

    Product::factory()->inactive()->create([
        'name' => 'Inactive Latest Product',
        'created_at' => now()->addDay(),
        'updated_at' => now()->addDay(),
    ]);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Product 3')
        ->assertSee('Product 6')
        ->assertDontSee('Product 1')
        ->assertDontSee('Product 2')
        ->assertDontSee('Inactive Latest Product')
        ->assertSee(route('products.index'));
});
