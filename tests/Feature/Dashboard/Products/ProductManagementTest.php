<?php

use App\Livewire\Dashboard\Products\Create;
use App\Livewire\Dashboard\Products\Edit;
use App\Livewire\Dashboard\Products\Index;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Notifications\ProductActivityNotification;
use App\Services\Dashboard\Products\DeleteProductService;
use App\Services\Dashboard\Products\ForceDeleteProductService;
use App\Services\Dashboard\Products\RestoreProductService;
use App\Services\Dashboard\Products\SaveProductService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

it('protects product management routes and livewire actions from non-admin users', function () {
    $customer = User::factory()->create();

    $this->actingAs($customer, 'admin')
        ->get(route('dashboard.products.index'))
        ->assertForbidden();

    Livewire::actingAs($customer, 'admin')
        ->test(Index::class)
        ->assertForbidden();
});

it('lists non-deleted products in all products and only soft-deleted products in deleted products', function () {
    $admin = User::factory()->admin()->create();
    $active = Product::factory()->for($admin, 'creator')->create(['name' => 'Active Product']);
    $inactive = Product::factory()->for($admin, 'creator')->inactive()->create(['name' => 'Inactive Product']);
    $deleted = Product::factory()->for($admin, 'creator')->create(['name' => 'Deleted Product']);
    $deleted->delete();

    $component = Livewire::actingAs($admin, 'admin')->test(Index::class)
        ->assertSee('Active Product')
        ->assertSee('Inactive Product')
        ->assertDontSee('Deleted Product');

    expect($component->instance()->products->pluck('id')->all())->toContain($active->id, $inactive->id);

    $component->set('tab', 'deleted')
        ->assertSee('Deleted Product')
        ->assertDontSee('Active Product')
        ->assertDontSee('Inactive Product');

    expect($component->instance()->products->pluck('id')->all())->toBe([$deleted->id]);
});

it('isolates product listings and every direct management action by admin ownership', function () {
    $owner = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();
    $owned = Product::factory()->for($owner, 'creator')->create(['name' => 'Owned Product']);
    $other = Product::factory()->for($otherAdmin, 'creator')->create(['name' => 'Other Admin Product']);
    $deletedOther = Product::factory()->for($otherAdmin, 'creator')->create(['name' => 'Other Deleted Product']);
    $deletedOther->delete();

    Livewire::actingAs($owner, 'admin')
        ->test(Index::class)
        ->assertSee('Owned Product')
        ->assertDontSee('Other Admin Product')
        ->call('deleteProduct', $other->id)
        ->assertStatus(404);

    Livewire::actingAs($owner, 'admin')
        ->test(Index::class)
        ->set('tab', 'deleted')
        ->assertDontSee('Other Deleted Product')
        ->call('restoreProduct', $deletedOther->id)
        ->assertStatus(404);

    Livewire::actingAs($owner, 'admin')
        ->test(Index::class)
        ->call('forceDeleteProduct', $deletedOther->id)
        ->assertStatus(404);

    $this->actingAs($owner, 'admin')
        ->get(route('dashboard.products.show', $other))
        ->assertNotFound();

    $this->get(route('dashboard.products.edit', $other))
        ->assertNotFound();

    expect($owned->fresh())->not->toBeNull()
        ->and($other->fresh())->not->toBeNull()
        ->and($deletedOther->fresh())->not->toBeNull();

    expect(fn () => app(DeleteProductService::class)->handle($other, $owner))
        ->toThrow(ModelNotFoundException::class);
    expect(fn () => app(RestoreProductService::class)->handle($deletedOther, $owner))
        ->toThrow(ModelNotFoundException::class);
    expect(fn () => app(ForceDeleteProductService::class)->handle($deletedOther, $owner))
        ->toThrow(ModelNotFoundException::class);
});

it('rejects product saves from non-admins and prevents admins from updating another admins product through the service', function () {
    $owner = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();
    $customer = User::factory()->create();
    $product = Product::factory()->for($owner, 'creator')->create();
    $data = [
        'name' => 'Updated Name',
        'description' => null,
        'price' => '10.00',
        'currency' => 'USD',
        'is_active' => true,
    ];

    expect(fn () => app(SaveProductService::class)->handle($data, $customer))
        ->toThrow(AuthorizationException::class);
    expect(fn () => app(SaveProductService::class)->handle($data, $otherAdmin, $product))
        ->toThrow(ModelNotFoundException::class);

    expect($product->fresh()->name)->not->toBe('Updated Name');
});

it('applies status and sorting filters in both product tabs', function () {
    $admin = User::factory()->admin()->create();
    Product::factory()->for($admin, 'creator')->create(['name' => 'Active New', 'price' => 9000, 'created_at' => now()->addDay(), 'updated_at' => now()->addDay()]);
    Product::factory()->for($admin, 'creator')->create(['name' => 'Active Cheap', 'price' => 1000, 'created_at' => now(), 'updated_at' => now()]);
    Product::factory()->for($admin, 'creator')->inactive()->create(['name' => 'Inactive Product', 'price' => 500]);
    $deletedActive = Product::factory()->for($admin, 'creator')->create(['name' => 'Deleted Active', 'price' => 3000]);
    $deletedActive->delete();
    $deletedInactive = Product::factory()->for($admin, 'creator')->inactive()->create(['name' => 'Deleted Inactive', 'price' => 2000]);
    $deletedInactive->delete();

    $component = Livewire::actingAs($admin, 'admin')->test(Index::class)
        ->call('applyFilters', 'active', 'price_asc')
        ->assertSee('Active Cheap')
        ->assertDontSee('Inactive Product');

    expect($component->instance()->products->pluck('price')->all())->toBe([1000, 9000]);

    $component->call('applyFilters', 'inactive', 'price_desc')
        ->assertSee('Inactive Product')
        ->assertDontSee('Active New');

    expect($component->instance()->products->pluck('price')->all())->toBe([500]);

    $component->set('tab', 'deleted')
        ->assertSee('Deleted Inactive')
        ->assertDontSee('Deleted Active');

    expect($component->instance()->products->pluck('id')->all())->toBe([$deletedInactive->id]);

    $component->call('applyFilters', 'active', 'newest')
        ->assertSee('Deleted Active')
        ->assertDontSee('Deleted Inactive');
});

it('searches both tabs and applies search together with filters', function () {
    $admin = User::factory()->admin()->create();
    Product::factory()->for($admin, 'creator')->create(['name' => 'Copper Active', 'slug' => 'copper-active']);
    Product::factory()->for($admin, 'creator')->inactive()->create(['name' => 'Copper Inactive', 'slug' => 'copper-inactive']);
    $deleted = Product::factory()->for($admin, 'creator')->create(['name' => 'Copper Deleted', 'slug' => 'copper-deleted']);
    $deleted->delete();
    Product::factory()->for($admin, 'creator')->create(['name' => 'Blue Active', 'slug' => 'blue-active']);

    $component = Livewire::actingAs($admin, 'admin')->test(Index::class)
        ->set('search', 'copper')
        ->assertSee('Copper Active')
        ->assertSee('Copper Inactive')
        ->assertDontSee('Blue Active')
        ->call('applyFilters', 'inactive', 'newest')
        ->assertSee('Copper Inactive')
        ->assertDontSee('Copper Active');

    $component->set('tab', 'deleted')
        ->assertDontSee('Copper Deleted')
        ->assertDontSee('Copper Inactive');

    $component->call('applyFilters', 'active', 'newest')
        ->assertSee('Copper Deleted')
        ->assertSet('search', 'copper');
});

it('keeps pagination independent for all and deleted products', function () {
    $admin = User::factory()->admin()->create();
    Product::factory()->for($admin, 'creator')->count(13)->create();
    Product::factory()->for($admin, 'creator')->count(13)->create()->each(fn (Product $product) => $product->delete());

    $component = Livewire::actingAs($admin, 'admin')->test(Index::class)
        ->call('nextPage', 'allProductsPage');

    expect($component->instance()->products->currentPage())->toBe(2)
        ->and($component->instance()->products->count())->toBe(3);

    $component->set('tab', 'deleted');

    expect($component->instance()->products->currentPage())->toBe(1)
        ->and($component->instance()->products->count())->toBe(10);

    $component->call('nextPage', 'deletedProductsPage');
    expect($component->instance()->products->currentPage())->toBe(2)
        ->and($component->instance()->products->count())->toBe(3);

    $component->set('tab', 'all');
    expect($component->instance()->products->currentPage())->toBe(2)
        ->and($component->instance()->products->count())->toBe(3);
});

it('resets both product paginators when the search or applied filters change', function () {
    $admin = User::factory()->admin()->create();
    Product::factory()->for($admin, 'creator')->count(13)->create();
    Product::factory()->for($admin, 'creator')->inactive()->count(13)->create();

    $component = Livewire::actingAs($admin, 'admin')->test(Index::class)
        ->call('nextPage', 'allProductsPage')
        ->call('nextPage', 'allProductsPage')
        ->set('search', 'no-match');

    expect($component->instance()->products->currentPage())->toBe(1)
        ->and($component->instance()->products->total())->toBe(0);

    $component->set('search', '')
        ->call('applyFilters', 'inactive', 'oldest')
        ->assertSet('status', 'inactive')
        ->assertSet('sort', 'oldest');

    expect($component->instance()->products->currentPage())->toBe(1)
        ->and($component->instance()->products->total())->toBe(13);
});

it('sorts products by newest and oldest dates and applies price sorting before pagination', function () {
    $admin = User::factory()->admin()->create();
    $older = Product::factory()->for($admin, 'creator')->create(['price' => 1000, 'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)]);
    $newer = Product::factory()->for($admin, 'creator')->create(['price' => 5000, 'created_at' => now(), 'updated_at' => now()]);
    Product::factory()->for($admin, 'creator')->create(['price' => 3000, 'created_at' => now(), 'updated_at' => now()]);

    $newer->created_at = now()->addDay();
    $newer->updated_at = $newer->created_at;
    $newer->save();

    $component = Livewire::actingAs($admin, 'admin')->test(Index::class)
        ->call('applyFilters', '', 'newest');

    expect($component->instance()->products->first()->is($newer))->toBeTrue();

    $component->call('applyFilters', '', 'oldest');
    expect($component->instance()->products->first()->is($older))->toBeTrue();

    $component->call('applyFilters', '', 'price_asc');
    expect($component->instance()->products->pluck('price')->all())->toBe([1000, 3000, 5000]);

    $component->call('applyFilters', '', 'price_desc');
    expect($component->instance()->products->pluck('price')->all())->toBe([5000, 3000, 1000]);
});

it('keeps view switching in Alpine and exposes only the two filters', function () {
    $admin = User::factory()->admin()->create();
    $component = Livewire::actingAs($admin, 'admin')->test(Index::class);

    expect(property_exists($component->instance(), 'displayMode'))->toBeFalse()
        ->and(property_exists($component->instance(), 'currency'))->toBeFalse()
        ->and($component->html())->toContain("displayMode: 'table'")
        ->and($component->html())->toContain('x-model="pending.status"')
        ->and($component->html())->toContain('x-model="pending.sort"')
        ->and($component->html())->not->toContain('x-model="pending.currency"')
        ->and($component->html())->toContain("displayMode = 'grid'")
        ->and($component->html())->toContain("displayMode = 'table'");
});

it('aligns product identity content to the RTL start of the dashboard table cell', function () {
    $admin = User::factory()->admin()->create();
    Product::factory()->for($admin, 'creator')->create();

    $html = Livewire::actingAs($admin, 'admin')->test(Index::class)->html();

    expect($html)->toContain('text-start align-middle')
        ->and($html)->toContain('flex min-w-0 items-center justify-start gap-3');
});

it('places dashboard search and view controls above full-width filters', function () {
    $admin = User::factory()->admin()->create();
    $html = Livewire::actingAs($admin, 'admin')->test(Index::class)->html();

    expect(strpos($html, 'id="product_search"'))->toBeLessThan(strpos($html, 'x-model="pending.status"'))
        ->and(strpos($html, 'aria-label="طريقة عرض المنتجات"'))->toBeLessThan(strpos($html, 'x-model="pending.status"'))
        ->and($html)->toContain('min-w-0 w-full flex-1 sm:w-auto')
        ->and($html)->not->toContain('<tr class="bg-surface">');
});

it('validates dashboard filter values and product identifiers', function () {
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->for($admin, 'creator')->create();

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->call('applyFilters', 'deleted', 'newest')
        ->assertHasErrors(['status'])
        ->call('applyFilters', '', 'unsupported')
        ->assertHasErrors(['sort'])
        ->call('deleteProduct', 'not-a-ulid')
        ->assertHasErrors(['productId']);

    expect($product->fresh())->not->toBeNull();
});

it('creates products using server-side creator, minor-unit price, stored image, and a success toast', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin, 'admin')
        ->test(Create::class)
        ->set('name', 'Canvas Tote')
        ->set('description', 'A durable bag.')
        ->set('price', '25.50')
        ->set('is_active', true)
        ->set('image', UploadedFile::fake()->image('tote.jpg'))
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.products.index'))
        ->assertSessionHas('toast');

    $product = Product::query()->where('name', 'Canvas Tote')->firstOrFail();

    expect($product->created_by)->toBe($admin->id)
        ->and($product->price)->toBe(2550)
        ->and($product->currency)->toBe('USD')
        ->and($product->is_active)->toBeTrue();

    Storage::disk('public')->assertExists($product->image);

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.products.show', $product))
        ->assertOk()
        ->assertSee(Storage::disk('public')->url($product->image), false);
});

it('validates product price and image uploads', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin, 'admin')
        ->test(Create::class)
        ->set('name', 'Invalid Product')
        ->set('price', '-1')
        ->set('image', UploadedFile::fake()->create('document.pdf', 200, 'application/pdf'))
        ->call('save')
        ->assertHasErrors(['price', 'image']);
});

it('does not accept a client-editable product currency', function () {
    $admin = User::factory()->admin()->create();
    $component = Livewire::actingAs($admin, 'admin')->test(Create::class);

    expect(property_exists($component->instance(), 'currency'))->toBeFalse();
});

it('shows a read-only slug generated by the same uniqueness rules in create and edit forms', function () {
    $admin = User::factory()->admin()->create();
    Product::factory()->for($admin, 'creator')->create(['slug' => 'canvas-tote']);

    $create = Livewire::actingAs($admin, 'admin')->test(Create::class)
        ->set('name', 'Canvas Tote');

    expect($create->html())->toContain('value="canvas-tote-1"')
        ->and($create->html())->toMatch('/id="product_slug"[^>]*readonly/');

    $product = Product::factory()->for($admin, 'creator')->create(['name' => 'Original Tote', 'slug' => 'original-tote']);
    $edit = Livewire::actingAs($admin, 'admin')->test(Edit::class, ['product' => $product])
        ->set('name', 'Canvas Tote');

    expect($edit->html())->toContain('value="canvas-tote-1"')
        ->and($edit->html())->toMatch('/id="product_slug"[^>]*readonly/');
});

it('uses one browser object URL preview with the Livewire upload input and revokes it on replacement or removal', function () {
    $admin = User::factory()->admin()->create();
    $html = Livewire::actingAs($admin, 'admin')->test(Create::class)->html();

    expect($html)->toContain('wire:model="image"')
        ->and($html)->toContain('x-on:change="selectImage($event)"')
        ->and($html)->toContain('URL.createObjectURL(file)')
        ->and($html)->toContain('URL.revokeObjectURL(this.previewUrl)')
        ->and($html)->not->toContain('preview-file');
});

it('allows an administrator to remove a newly selected image before saving', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin, 'admin')
        ->test(Create::class)
        ->set('image', UploadedFile::fake()->image('selected.jpg'))
        ->call('removeImage')
        ->assertSet('image', null)
        ->assertHasNoErrors('image');
});

it('updates a product and stores a success toast', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();
    $path = UploadedFile::fake()->image('old.jpg')->storePublicly('products', 'public');
    $product = Product::factory()->for($admin, 'creator')->create(['name' => 'Old Name', 'price' => 1750, 'currency' => 'SAR', 'image' => $path]);

    Livewire::actingAs($admin, 'admin')
        ->test(Edit::class, ['product' => $product])
        ->set('name', 'Updated Name')
        ->set('description', 'Updated description')
        ->set('price', '19.25')
        ->set('is_active', false)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.products.show', $product))
        ->assertSessionHas('toast');

    expect($product->fresh()->name)->toBe('Updated Name')
        ->and($product->fresh()->price)->toBe(1925)
        ->and($product->fresh()->currency)->toBe('SAR')
        ->and($product->fresh()->image)->toBe($path)
        ->and($product->fresh()->is_active)->toBeFalse();

    Storage::disk('public')->assertExists($path);
});

it('replaces the stored product image and keeps shared images used by another product', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();
    $oldPath = UploadedFile::fake()->image('shared.jpg')->storePublicly('products', 'public');
    $product = Product::factory()->for($admin, 'creator')->create(['image' => $oldPath]);
    Product::factory()->for($admin, 'creator')->create(['image' => $oldPath]);
    $replacement = UploadedFile::fake()->image('replacement.jpg');

    Livewire::actingAs($admin, 'admin')
        ->test(Edit::class, ['product' => $product])
        ->set('image', $replacement)
        ->call('save')
        ->assertHasNoErrors();

    Storage::disk('public')->assertExists($oldPath);
    Storage::disk('public')->assertExists($product->fresh()->image);
    expect($product->fresh()->image)->not->toBe($oldPath);
});

it('soft deletes products and restores them from the deleted tab', function () {
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->for($admin, 'creator')->create();

    $component = Livewire::actingAs($admin, 'admin')->test(Index::class)
        ->call('deleteProduct', $product->id)
        ->assertDispatched('toast');

    expect($product->fresh()->trashed())->toBeTrue();

    $component->set('tab', 'deleted')
        ->assertSee($product->name)
        ->call('restoreProduct', $product->id)
        ->assertDispatched('toast')
        ->assertDontSee($product->name);

    expect(Product::query()->find($product->id))->not->toBeNull();
});

it('permanently deletes only soft-deleted products and their stored images after confirmation', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();
    $path = UploadedFile::fake()->image('deleted.jpg')->storePublicly('products', 'public');
    $product = Product::factory()->for($admin, 'creator')->create(['name' => 'Deleted Image Product', 'image' => $path]);
    $product->delete();
    $customer = User::factory()->create();
    $order = Order::create([
        'user_id' => $customer->id,
        'order_number' => 'ORD-DELETE-PRODUCT',
        'status' => 'pending',
        'subtotal' => 2000,
        'discount_amount' => 0,
        'total_amount' => 2000,
        'currency' => 'USD',
        'customer_email' => $customer->email,
    ]);
    $item = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'unit_price' => 2000,
        'quantity' => 1,
        'total_price' => 2000,
    ]);

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->set('tab', 'deleted')
        ->call('forceDeleteProduct', $product->id)
        ->assertDispatched('toast');

    $this->assertDatabaseMissing('products', ['id' => $product->id]);
    Storage::disk('public')->assertMissing($path);
    expect($item->fresh()->product_id)->toBeNull()
        ->and($item->fresh()->product_name)->toBe('Deleted Image Product');
});

it('limits the permanent deletion warning to the permanent delete action', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->assertSee('سيتم حذف جميع البيانات المرتبطة بهذا العنصر نهائيًا.')
        ->assertSee('force-delete');
});

it('paginates dashboard products in groups of ten using independent tab pages', function () {
    $admin = User::factory()->admin()->create();
    Product::factory()->for($admin, 'creator')->count(23)->create();

    $component = Livewire::actingAs($admin, 'admin')->test(Index::class);

    expect($component->instance()->products->perPage())->toBe(10)
        ->and($component->instance()->products->count())->toBe(10);

    $component->call('nextPage', 'allProductsPage');

    expect($component->instance()->products->currentPage())->toBe(2)
        ->and($component->instance()->products->count())->toBe(10);
});

it('does not remove an image still referenced by another product during permanent deletion', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();
    $path = UploadedFile::fake()->image('shared.jpg')->storePublicly('products', 'public');
    $deleted = Product::factory()->for($admin, 'creator')->create(['image' => $path]);
    $deleted->delete();
    Product::factory()->for($admin, 'creator')->create(['image' => $path]);

    expect(app(ForceDeleteProductService::class)->handle($deleted, $admin))->toBeTrue();

    Storage::disk('public')->assertExists($path);
});

it('permanently deletes products safely when the stored image file is already missing', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();
    $deleted = Product::factory()->for($admin, 'creator')->create(['image' => 'products/missing-image.jpg']);
    $deleted->delete();

    expect(app(ForceDeleteProductService::class)->handle($deleted, $admin))->toBeTrue();

    $this->assertDatabaseMissing('products', ['id' => $deleted->id]);
});

it('shows actual creator and creation date in separate product detail information boxes', function () {
    $creator = User::factory()->admin()->create(['name' => 'Product Creator']);
    $product = Product::factory()->for($creator, 'creator')->create([
        'slug' => 'actual-product-slug',
        'created_at' => now()->setDate(2026, 5, 14),
    ]);

    $this->actingAs($creator, 'admin')
        ->get(route('dashboard.products.show', $product))
        ->assertOk()
        ->assertSee('actual-product-slug')
        ->assertSee('Product Creator')
        ->assertSee($product->created_at->locale('ar')->translatedFormat('j F Y'))
        ->assertSee('الرابط المختصر')
        ->assertSee('أُضيف بواسطة')
        ->assertSee('تاريخ الإضافة');
});

it('persists one dashboard-visible notification for each successful product operation', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create(['name' => 'Dashboard Actor']);

    Livewire::actingAs($admin, 'admin')
        ->test(Create::class)
        ->set('name', 'Notification Product')
        ->set('price', '10.00')
        ->call('save')
        ->assertHasNoErrors();

    $product = Product::query()->where('name', 'Notification Product')->firstOrFail();
    $assertNotification = function (string $operation) use ($admin, $product): void {
        $notification = $admin->notifications()
            ->where('type', ProductActivityNotification::class)
            ->where('data->operation', $operation)
            ->latest()
            ->first();

        expect($notification)->not->toBeNull()
            ->and(Str::isUlid($notification->id))->toBeTrue()
            ->and($notification->data['product_id'])->toBe($product->id)
            ->and($notification->data['product_name'])->toBe('Notification Product')
            ->and($notification->data['actor_id'])->toBe($admin->id)
            ->and($notification->unread())->toBeTrue();

        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'notifiable_id' => $admin->id,
            'type' => ProductActivityNotification::class,
        ]);
    };

    $assertNotification('created');

    Livewire::actingAs($admin, 'admin')
        ->test(Edit::class, ['product' => $product])
        ->set('price', '11.00')
        ->call('save')
        ->assertHasNoErrors();

    $product->refresh();
    $assertNotification('updated');

    Livewire::actingAs($admin, 'admin')->test(Index::class)->call('deleteProduct', $product->id);
    $assertNotification('deleted');

    Livewire::actingAs($admin, 'admin')->test(Index::class)->call('restoreProduct', $product->id);
    $assertNotification('restored');

    Livewire::actingAs($admin, 'admin')->test(Index::class)->call('deleteProduct', $product->id);
    Livewire::actingAs($admin, 'admin')->test(Index::class)->call('forceDeleteProduct', $product->id);
    $assertNotification('permanently_deleted');

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.notifications.index'))
        ->assertOk()
        ->assertSee('Notification Product');

    expect($admin->notifications()->where('type', ProductActivityNotification::class)->count())->toBe(6);
});

it('does not create success notifications when product validation or authorization fails', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create();
    $product = Product::factory()->for($admin, 'creator')->create();

    Livewire::actingAs($admin, 'admin')
        ->test(Create::class)
        ->set('name', 'Invalid Product')
        ->set('price', '-1')
        ->call('save')
        ->assertHasErrors(['price']);

    Product::deleting(fn (Product $candidate): ?bool => $candidate->is($product) ? false : null);

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->call('deleteProduct', $product->id)
        ->assertDispatched('toast');

    Livewire::actingAs($customer, 'admin')
        ->test(Index::class)
        ->assertForbidden();

    expect($admin->notifications()->where('type', ProductActivityNotification::class)->count())->toBe(0)
        ->and($customer->notifications()->where('type', ProductActivityNotification::class)->count())->toBe(0)
        ->and($product->fresh())->not->toBeNull()
        ->and($product->fresh()->trashed())->toBeFalse();
});

it('requires an administrator and a deleted product for permanent deletion', function () {
    $customer = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $deleted = Product::factory()->for($admin, 'creator')->create();
    $deleted->delete();

    Livewire::actingAs($customer, 'admin')
        ->test(Index::class)
        ->assertForbidden();

    $active = Product::factory()->for($admin, 'creator')->create();

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->call('forceDeleteProduct', $active->id)
        ->assertStatus(404);

    expect($active->fresh())->not->toBeNull();
});

it('allows an administrator to view product details', function () {
    $admin = User::factory()->admin()->create();
    $product = Product::factory()->for($admin, 'creator')->create(['name' => 'Dashboard Product']);

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.products.show', $product))
        ->assertOk()
        ->assertSee('Dashboard Product');
});
