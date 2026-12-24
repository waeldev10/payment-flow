<?php

use App\Enums\OrderStatus;
use App\Livewire\Orders\Actions;
use App\Livewire\Storefront\Orders\Index;
use App\Models\Order;
use App\Models\User;
use Livewire\Livewire;
use Tests\Support\OrderTestHelpers;

it('searches customer orders by order number, product name, and email with customer isolation', function () {
    $customer = User::factory()->create(['email' => 'buyer@example.com']);
    $other = User::factory()->create();

    $ownOrder = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-ALPHA',
        'customer_email' => 'buyer@example.com',
    ]);
    OrderTestHelpers::createOrderItem($ownOrder, 'Gold Watch');
    $otherOrder = Order::factory()->for($other)->create(['order_number' => 'ORD-OTHER']);
    OrderTestHelpers::createOrderItem($otherOrder, 'Silver Ring');

    $component = Livewire::actingAs($customer, 'web')->test(Index::class);

    $component->set('search', 'gold')
        ->assertSee('ORD-ALPHA')
        ->assertDontSee('ORD-OTHER');

    $component->set('search', 'ORD-ALPHA')
        ->assertSee('ORD-ALPHA')
        ->assertDontSee('ORD-OTHER');

    $component->set('search', 'buyer@example.com')
        ->assertSee('ORD-ALPHA')
        ->assertDontSee('ORD-OTHER');

    $component->set('search', 'ORD-OTHER')
        ->assertDontSee('ORD-ALPHA')
        ->assertDontSee('ORD-OTHER');
});

it('filters customer orders by status, date range, and combined filters', function () {
    $customer = User::factory()->create();
    $oldPaid = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-OLD-PAID',
        'status' => OrderStatus::Paid,
        'created_at' => now()->subDays(10),
        'updated_at' => now()->subDays(10),
    ]);
    $recentPending = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-RECENT-PENDING',
        'status' => OrderStatus::Pending,
        'created_at' => now()->subDay(),
        'updated_at' => now()->subDay(),
    ]);
    OrderTestHelpers::createOrderItem($recentPending, 'Recent Product');
    $recentPaid = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-RECENT-PAID',
        'status' => OrderStatus::Paid,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    OrderTestHelpers::createOrderItem($recentPaid, 'Recent Product');

    $component = Livewire::actingAs($customer, 'web')->test(Index::class);

    $component->call('applyFilters', OrderStatus::Paid->value, '', '')
        ->assertSee('ORD-OLD-PAID')
        ->assertSee('ORD-RECENT-PAID')
        ->assertDontSee('ORD-RECENT-PENDING');

    $component->call('applyFilters', '', now()->subDays(2)->toDateString(), now()->toDateString())
        ->assertSee('ORD-RECENT-PAID')
        ->assertSee('ORD-RECENT-PENDING')
        ->assertDontSee('ORD-OLD-PAID');

    $component->call('applyFilters', OrderStatus::Paid->value, now()->subDays(2)->toDateString(), now()->toDateString())
        ->set('search', 'recent product')
        ->assertSee('ORD-RECENT-PAID')
        ->assertDontSee('ORD-RECENT-PENDING')
        ->assertDontSee('ORD-OLD-PAID');
});

it('validates the date range and clears customer order filters', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['order_number' => 'ORD-RESET']);

    $component = Livewire::actingAs($customer, 'web')->test(Index::class)
        ->call('applyFilters', '', now()->toDateString(), now()->toDateString())
        ->assertSet('status', '')
        ->assertSet('dateFrom', now()->toDateString())
        ->assertSet('dateTo', now()->toDateString());

    $component->call('applyFilters', '', now()->toDateString(), now()->subDay()->toDateString())
        ->assertHasErrors(['dateTo'])
        ->assertSet('dateFrom', now()->toDateString());

    $component->call('clearFilters')
        ->assertSet('search', '')
        ->assertSet('status', '')
        ->assertSet('dateFrom', '')
        ->assertSet('dateTo', '')
        ->assertSee('ORD-RESET');
});

it('excludes soft deleted orders from customer listings and actions', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['order_number' => 'ORD-SOFT-DELETED']);
    $order->delete();

    Livewire::actingAs($customer, 'web')
        ->test(Index::class)
        ->assertDontSee('ORD-SOFT-DELETED');

    Livewire::actingAs($customer, 'web')
        ->test(Actions::class, ['orderId' => $order->id, 'context' => 'storefront'])
        ->assertStatus(404);

    $this->actingAs($customer, 'web')
        ->get(route('orders.show', $order))
        ->assertNotFound();
});

it('supports end-date-only filtering and clears reversed dates loaded from the URL', function () {
    $customer = User::factory()->create();
    $old = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-OLD-BY-DATE',
        'created_at' => now()->subDays(10),
        'updated_at' => now()->subDays(10),
    ]);
    $recent = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-RECENT-BY-DATE',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    Order::factory()->for($customer)->create([
        'order_number' => 'ORD-FUTURE-BY-DATE',
        'created_at' => now()->addDay(),
        'updated_at' => now()->addDay(),
    ]);

    Livewire::actingAs($customer, 'web')
        ->test(Index::class)
        ->call('applyFilters', '', '', now()->toDateString())
        ->assertHasNoErrors()
        ->assertSee('ORD-OLD-BY-DATE')
        ->assertSee('ORD-RECENT-BY-DATE')
        ->assertDontSee('ORD-FUTURE-BY-DATE');

    expect($old->fresh())->not->toBeNull()
        ->and($recent->fresh())->not->toBeNull();

    Livewire::withQueryParams([
        'from' => now()->toDateString(),
        'to' => now()->subDay()->toDateString(),
    ])
        ->actingAs($customer, 'web')
        ->test(Index::class)
        ->assertSet('dateFrom', '')
        ->assertSet('dateTo', '')
        ->assertSee('ORD-OLD-BY-DATE')
        ->assertSee('ORD-RECENT-BY-DATE')
        ->assertSee('ORD-FUTURE-BY-DATE');
});

it('renders custom date pickers with linked bounds in a responsive filter layout', function () {
    $customer = User::factory()->create();

    $response = $this->actingAs($customer, 'web')->get(route('orders.index'));

    $response->assertOk()
        ->assertSee('datePicker(', false)
        ->assertSee('x-modelable="value"', false)
        ->assertSee('x-model="pending.dateFrom"', false)
        ->assertSee('x-model="pending.dateTo"', false)
        ->assertSee('x-bind:data-max-date="pending.dateTo"', false)
        ->assertSee('x-bind:data-min-date="pending.dateFrom"', false)
        ->assertSee('role="dialog"', false)
        ->assertSee('flex flex-col gap-3 lg:flex-row lg:items-end', false)
        ->assertSee('sm:w-44', false)
        ->assertDontSee('type="date"', false);

    expect($response->getContent())->toContain('aria-label="اختيار من تاريخ"')
        ->toContain('aria-label="اختيار إلى تاريخ"');
});

it('loads customer orders ten at a time with no duplicates and hides load more at the end', function () {
    $customer = User::factory()->create();
    $other = User::factory()->create();
    Order::factory()->count(23)->for($customer)->create();
    Order::factory()->count(5)->for($other)->create();

    $component = Livewire::actingAs($customer, 'web')->test(Index::class)
        ->assertSee('wire:click="loadMore"', false);

    expect($component->instance()->orders->total())->toBe(23)
        ->and($component->instance()->orders->perPage())->toBe(10)
        ->and($component->instance()->orders->count())->toBe(10);

    $firstPageIds = $component->instance()->orders->pluck('id')->all();

    $component->call('loadMore');

    $secondPageIds = $component->instance()->orders->pluck('id')->all();

    expect($component->instance()->orders->count())->toBe(20)
        ->and(array_unique($secondPageIds))->toHaveCount(20)
        ->and(array_intersect($firstPageIds, $secondPageIds))->toHaveCount(10);

    $component->call('loadMore');

    expect($component->instance()->orders->count())->toBe(23)
        ->and($component->instance()->orders->hasMorePages())->toBeFalse()
        ->and($component->instance()->orders->pluck('id')->unique())->toHaveCount(23);

    $component->assertDontSee('wire:click="loadMore"', false);
});

it('resets customer order pagination when filters change', function () {
    $customer = User::factory()->create();
    Order::factory()->count(23)->for($customer)->create(['status' => OrderStatus::Pending]);

    $component = Livewire::actingAs($customer, 'web')->test(Index::class)
        ->call('loadMore')
        ->call('loadMore');

    expect($component->instance()->orders->perPage())->toBe(30)
        ->and($component->instance()->orders->count())->toBe(23);

    $component->call('applyFilters', OrderStatus::Pending->value, '', '');

    expect($component->instance()->orders->perPage())->toBe(10)
        ->and($component->instance()->orders->currentPage())->toBe(1)
        ->and($component->instance()->orders->count())->toBe(10)
        ->and($component->instance()->orders->hasMorePages())->toBeTrue();

    $component->call('loadMore')
        ->set('search', 'ORD');

    expect($component->instance()->orders->perPage())->toBe(10)
        ->and($component->instance()->orders->currentPage())->toBe(1);
});
