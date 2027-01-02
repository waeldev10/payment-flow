<?php

use App\Enums\OrderStatus;
use App\Livewire\Storefront\Orders\Create;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Str;
use Livewire\Livewire;

it('requires a storefront customer to create an order and redirects a guest to login', function () {
    $product = Product::factory()->create();

    $this->post(route('products.orders.store', $product->slug), ['quantity' => 1])
        ->assertRedirect(route('login'));
});

it('creates an order from database pricing and saves purchase-time item snapshots', function () {
    $customer = User::factory()->create(['email' => 'buyer@example.com']);
    $product = Product::factory()->create(['name' => 'Snapshot Product', 'price' => 1250, 'currency' => 'SAR']);

    $response = $this->actingAs($customer, 'web')
        ->post(route('products.orders.store', $product->slug), [
            'quantity' => 3,
            'submission_key' => (string) Str::ulid(),
            'price' => 1,
            'currency' => 'USD',
            'total_amount' => 3,
            'user_id' => User::factory()->create()->id,
            'status' => 'paid',
        ]);

    $order = Order::query()->sole();
    $response->assertRedirect(route('orders.show', $order))
        ->assertSessionHas('toast', [
            'type' => 'success',
            'title' => __('orders.created_toast_title'),
            'message' => __('orders.created_toast_message'),
        ]);
    $product->update(['name' => 'Renamed Product', 'price' => 9999]);

    expect($order->user_id)->toBe($customer->id)
        ->and($order->status)->toBe(OrderStatus::Pending)
        ->and($order->subtotal)->toBe(3750)
        ->and($order->discount_amount)->toBe(0)
        ->and($order->total_amount)->toBe(3750)
        ->and($order->currency)->toBe('SAR')
        ->and($order->customer_email)->toBe('buyer@example.com')
        ->and($order->items)->toHaveCount(1)
        ->and($order->items->first()->product_name)->toBe('Snapshot Product')
        ->and($order->items->first()->unit_price)->toBe(1250)
        ->and($order->items->first()->quantity)->toBe(3)
        ->and($order->items->first()->total_price)->toBe(3750);
});

it('rejects inactive and soft-deleted products and invalid quantities', function () {
    $customer = User::factory()->create();
    $inactive = Product::factory()->inactive()->create();
    $deleted = Product::factory()->create();
    $deleted->delete();

    $this->actingAs($customer, 'web');

    $this->post(route('products.orders.store', $inactive->slug), ['quantity' => 1, 'submission_key' => (string) Str::ulid()])
        ->assertNotFound();

    $this->post(route('products.orders.store', $deleted->slug), ['quantity' => 1, 'submission_key' => (string) Str::ulid()])
        ->assertNotFound();

    $this->post(route('products.orders.store', Product::factory()->create()->slug), ['quantity' => 0, 'submission_key' => (string) Str::ulid()])
        ->assertSessionHasErrors('quantity')
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'error'
            && $toast['title'] === __('orders.create_failed_title')
            && $toast['message'] !== '');

    $this->post(route('products.orders.store', Product::factory()->create()->slug), ['quantity' => 101, 'submission_key' => (string) Str::ulid()])
        ->assertSessionHasErrors('quantity');

    expect(Order::query()->count())->toBe(0);
});

it('returns the same order when a product order form is submitted repeatedly', function () {
    $customer = User::factory()->create();
    $product = Product::factory()->create(['price' => 2500]);
    $submissionKey = (string) Str::ulid();
    $payload = ['quantity' => 2, 'submission_key' => $submissionKey];

    $first = $this->actingAs($customer, 'web')
        ->post(route('products.orders.store', $product->slug), $payload);
    $second = $this->post(route('products.orders.store', $product->slug), $payload);

    expect(Order::query()->count())->toBe(1);

    $order = Order::query()->sole();
    $first->assertRedirect(route('orders.show', $order));
    $second->assertRedirect(route('orders.show', $order));
});

it('lists and shows only the signed-in customer orders', function () {
    $customer = User::factory()->create();
    $other = User::factory()->create();
    $ownOrder = Order::factory()->for($customer)->create(['order_number' => 'ORD-CUSTOMER-OWN']);
    $otherOrder = Order::factory()->for($other)->create(['order_number' => 'ORD-CUSTOMER-OTHER']);

    $this->actingAs($customer, 'web')->get(route('orders.index'))
        ->assertOk()
        ->assertSee('ORD-CUSTOMER-OWN')
        ->assertDontSee('ORD-CUSTOMER-OTHER');

    $this->get(route('orders.show', $ownOrder))
        ->assertOk()
        ->assertSee($ownOrder->order_number);

    $this->get(route('orders.show', $otherOrder))
        ->assertNotFound();
});

it('renders custom quantity controls and a synchronized loading order button on the product page', function () {
    $product = Product::factory()->create(['price' => 1500]);

    $response = $this->get(route('products.show', $product->slug))
        ->assertOk()
        ->assertSee('aria-label="تقليل الكمية"', false)
        ->assertSee('aria-label="زيادة الكمية"', false)
        ->assertSee('x-bind:disabled="quantity <= 1"', false)
        ->assertSee('x-bind:disabled="quantity >= maxQuantity"', false)
        ->assertSee('wire:model="quantity"', false)
        ->assertSee('wire:loading.attr="readonly"', false)
        ->assertSee('wire:loading.attr="disabled"', false)
        ->assertSee('wire:target="create"', false)
        ->assertSee('wire:loading.remove.inline-flex', false)
        ->assertSee('wire:loading.inline-flex', false)
        ->assertSee('x-on:change="normalize()"', false)
        ->assertSee('x-on:blur="normalize()"', false)
        ->assertSee('min="1"', false)
        ->assertSee('max="100"', false)
        ->assertSee('quantity: 1', false)
        ->assertSee('جار إنشاء الطلب...')
        ->assertSee('يتم احتساب السعر النهائي على الخادم.');

    preg_match('/<input[^>]*name="quantity"[^>]*>/s', $response->getContent(), $matches);
    $quantityInput = $matches[0] ?? '';

    expect($quantityInput)->toContain('wire:model="quantity"')
        ->toContain('x-model.number="quantity"')
        ->toContain('x-on:change="normalize()"')
        ->toContain('wire:loading.attr="readonly"')
        ->toContain('min="1"')
        ->toContain('max="100"')
        ->not->toContain('disabled');
});

it('shows a login-required modal to guests on the product order form', function () {
    $product = Product::factory()->create();

    $this->get(route('products.show', $product->slug))
        ->assertOk()
        ->assertSee('تسجيل الدخول مطلوب')
        ->assertSee('يرجى تسجيل الدخول إلى حسابك لإتمام الطلب.')
        ->assertSee('isGuest: true', false)
        ->assertSee('role="dialog"', false)
        ->assertSee('aria-modal="true"', false)
        ->assertSee('aria-label="إغلاق نافذة تسجيل الدخول"', false)
        ->assertSee('href="'.route('login').'"', false)
        ->assertSee('x-on:click="handleOrderClick($event)"', false);
});

it('creates an order through livewire and redirects with wire:navigate', function () {
    $customer = User::factory()->create();
    $product = Product::factory()->create(['price' => 1250, 'currency' => 'SAR']);

    $component = Livewire::actingAs($customer, 'web')
        ->test(Create::class, ['product' => $product])
        ->set('quantity', '3')
        ->call('create')
        ->assertHasNoErrors();

    $order = Order::query()->sole();

    $component->assertRedirect(route('orders.show', $order));

    expect(session('toast'))->toBe([
        'type' => 'success',
        'title' => __('orders.created_toast_title'),
        'message' => __('orders.created_toast_message'),
    ])
        ->and($component->effects['redirectUsingNavigate'] ?? false)->toBeTrue()
        ->and($order->user_id)->toBe($customer->id)
        ->and($order->total_amount)->toBe(3750)
        ->and($order->currency)->toBe('SAR');
});

it('keeps guests from creating orders through the livewire order form', function () {
    $product = Product::factory()->create();

    Livewire::test(Create::class, ['product' => $product])
        ->set('quantity', 2)
        ->call('create')
        ->assertDispatched('open-login-modal')
        ->assertNoRedirect();

    expect(Order::query()->count())->toBe(0);
});

it('validates the quantity in the livewire order form', function () {
    $customer = User::factory()->create();
    $product = Product::factory()->create();

    Livewire::actingAs($customer, 'web')
        ->test(Create::class, ['product' => $product])
        ->set('quantity', 0)
        ->call('create')
        ->assertHasErrors('quantity')
        ->assertDispatched('toast');

    Livewire::actingAs($customer, 'web')
        ->test(Create::class, ['product' => $product])
        ->set('quantity', 101)
        ->call('create')
        ->assertHasErrors('quantity')
        ->assertDispatched('toast');

    expect(Order::query()->count())->toBe(0);
});

it('rejects malformed quantity values and missing submission keys', function () {
    $customer = User::factory()->create();
    $product = Product::factory()->create();

    $this->actingAs($customer, 'web');

    $this->post(route('products.orders.store', $product->slug), [
        'quantity' => 'not-a-number',
        'submission_key' => (string) Str::ulid(),
    ])->assertSessionHasErrors('quantity');

    $this->post(route('products.orders.store', $product->slug), [
        'quantity' => -1,
        'submission_key' => (string) Str::ulid(),
    ])->assertSessionHasErrors('quantity');

    $this->post(route('products.orders.store', $product->slug), [
        'quantity' => 0,
        'submission_key' => (string) Str::ulid(),
    ])->assertSessionHasErrors('quantity');

    $this->post(route('products.orders.store', $product->slug), [
        'quantity' => 2,
    ])->assertSessionHasErrors('submission_key');

    expect(Order::query()->count())->toBe(0);
});

it('ignores client supplied item prices, subtotals, and quantities beyond the validated value', function () {
    $customer = User::factory()->create();
    $product = Product::factory()->create(['price' => 700, 'currency' => 'USD']);

    $this->actingAs($customer, 'web')
        ->post(route('products.orders.store', $product->slug), [
            'quantity' => 2,
            'submission_key' => (string) Str::ulid(),
            'subtotal' => 1,
            'discount_amount' => 999999,
            'total_amount' => 1,
            'unit_price' => 1,
            'total_price' => 1,
            'product_name' => 'Forged Product',
            'currency' => 'SAR',
        ])
        ->assertRedirect();

    $order = Order::query()->sole();
    $item = $order->items()->sole();

    expect($order->subtotal)->toBe(1400)
        ->and($order->discount_amount)->toBe(0)
        ->and($order->total_amount)->toBe(1400)
        ->and($order->currency)->toBe('USD')
        ->and($item->product_name)->toBe($product->name)
        ->and($item->unit_price)->toBe(700)
        ->and($item->quantity)->toBe(2)
        ->and($item->total_price)->toBe(1400);
});
