<?php

use App\Enums\OrderStatus;
use App\Livewire\Dashboard\Orders\Index as OrdersIndex;
use App\Livewire\Dashboard\Products\Index as ProductsIndex;
use App\Livewire\Dashboard\Users\Index as UsersIndex;
use App\Models\Order;
use App\Models\User;
use Livewire\Livewire;

it('uses the shared confirmation dialog with consistent Arabic action labels', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create(['name' => 'Dialog Customer']);

    $cancelled = Order::factory()->for($customer)->create([
        'status' => OrderStatus::Cancelled,
        'order_number' => 'ORD-CANCELLED-001',
    ]);

    // Orders: delete confirmation for cancelled orders uses the shared dialog.
    Livewire::actingAs($admin, 'admin')
        ->test(OrdersIndex::class)
        ->assertSee('إلغاء')
        ->assertSee('تأكيد الحذف')
        ->assertSee('aria-modal="true"', false);

    // Users: delete/restore/force-delete confirmation uses the shared dialog.
    Livewire::actingAs($admin, 'admin')
        ->test(UsersIndex::class)
        ->assertSee('إلغاء')
        ->assertSee('تأكيد الحذف')
        ->assertSee('تأكيد الحذف النهائي')
        ->assertSee('تأكيد الاستعادة');

    // Products: delete/force-delete confirmation uses the shared dialog.
    Livewire::actingAs($admin, 'admin')
        ->test(ProductsIndex::class)
        ->assertSee('إلغاء')
        ->assertSee('تأكيد الحذف')
        ->assertSee('تأكيد الحذف النهائي')
        ->assertSee('تأكيد الاستعادة');
});

it('renders confirmation dialogs right-aligned in RTL', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create();

    Order::factory()->for($customer)->create([
        'status' => OrderStatus::Cancelled,
        'order_number' => 'ORD-RTL-001',
    ]);

    $component = Livewire::actingAs($admin, 'admin')->test(OrdersIndex::class);

    // Modal title/description and action area are aligned to the RTL start (right).
    $component->assertSee('text-start')
        ->assertSee('justify-start')
        ->assertSee('aria-modal="true"', false);
});

it('renders the dashboard sidebar with collapsed/expanded markup contracts', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.orders.index'))
        ->assertSee('data-dashboard-sidebar')
        ->assertSee('sidebar-ambient')
        ->assertSee('lg:w-72')
        ->assertSee('lg:w-20')
        ->assertSee('collapse-tip');
});
