<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Livewire\Dashboard\Orders\Index;
use App\Livewire\Orders\Actions;
use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderActivityNotification;
use App\Services\Orders\ForceDeleteOrderService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Support\OrderTestHelpers;

it('protects dashboard order listing and details with admin authorization', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create();

    $this->get(route('dashboard.orders.index'))
        ->assertRedirect(route('admin.login'));

    $this->actingAs($customer, 'admin')->get(route('dashboard.orders.index'))
        ->assertForbidden();

    $this->get(route('dashboard.orders.show', $order))
        ->assertForbidden();

    Livewire::actingAs($customer, 'admin')
        ->test(Index::class)
        ->assertForbidden();

    Livewire::actingAs($customer, 'admin')
        ->test(Actions::class, ['orderId' => $order->id, 'context' => 'dashboard'])
        ->assertStatus(403);
});

it('searches, filters, and paginates dashboard orders with customer information', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create(['name' => 'Searchable Customer', 'email' => 'searchable@example.com']);
    $first = Order::factory()->for($customer)->create(['order_number' => 'ORD-SEARCH-001', 'created_at' => now()->subDay(), 'updated_at' => now()->subDay()]);
    Order::factory()->for($customer)->create(['order_number' => 'ORD-SEARCH-002', 'status' => OrderStatus::Paid]);
    Order::factory()->count(11)->create();

    $component = Livewire::actingAs($admin, 'admin')->test(Index::class)
        ->set('search', 'searchable@example.com')
        ->assertSee('ORD-SEARCH-001')
        ->assertSee('Searchable Customer')
        ->assertSee('ORD-SEARCH-002');

    $component->call('applyFilters', OrderStatus::Paid->value, '', '')
        ->assertSee('ORD-SEARCH-002')
        ->assertDontSee('ORD-SEARCH-001');

    $component->set('search', '')
        ->call('applyFilters', '', now()->toDateString(), now()->toDateString())
        ->assertDontSee('ORD-SEARCH-001');

    expect($component->instance()->orders->total())->toBe(12);

    $component->set('search', '')
        ->call('clearFilters')
        ->call('nextPage');

    expect($component->instance()->orders->perPage())->toBe(10)
        ->and($component->instance()->orders->total())->toBe(13)
        ->and($component->instance()->orders->currentPage())->toBe(2);

    $this->actingAs($admin, 'admin')->get(route('dashboard.orders.show', $first))
        ->assertOk()
        ->assertSee($first->order_number)
        ->assertSee($first->customer_email);
});

it('renders active order statistics and avoids duplicate pagination borders', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create();

    Order::factory()->for($customer)->create(['status' => OrderStatus::Pending]);
    Order::factory()->for($customer)->count(2)->create(['status' => OrderStatus::Paid]);
    Order::factory()->for($customer)->create(['status' => OrderStatus::Cancelled]);
    Order::factory()->for($customer)->count(8)->create(['status' => OrderStatus::PartiallyRefunded]);
    Order::factory()->for($customer)->count(2)->create(['status' => OrderStatus::Refunded]);
    $deleted = Order::factory()->for($customer)->create(['status' => OrderStatus::Paid]);
    $deleted->delete();

    $component = Livewire::actingAs($admin, 'admin')->test(Index::class)
        ->assertSee('إجمالي الطلبات')
        ->assertSee('الطلبات قيد الانتظار')
        ->assertSee('الطلبات المدفوعة')
        ->assertSee('الطلبات الملغاة')
        ->assertSee('border-t border-border px-5 py-4', false)
        ->assertDontSee('border-t border-border px-4 py-3', false);

    expect($component->instance()->statistics())->toBe([
        'total' => 14,
        'pending' => 1,
        'paid' => 2,
        'cancelled' => 1,
    ]);

    $cancelled = Order::query()->where('status', OrderStatus::Cancelled)->sole();

    $component->call('deleteOrder', $cancelled->id);

    expect($component->instance()->statistics())->toBe([
        'total' => 13,
        'pending' => 1,
        'paid' => 2,
        'cancelled' => 0,
    ]);
});

it('supports end-date-only filtering and clears reversed dates loaded from the dashboard URL', function () {
    $admin = User::factory()->admin()->create();
    Order::factory()->create([
        'order_number' => 'ORD-ADMIN-OLD-DATE',
        'created_at' => now()->subDays(10),
        'updated_at' => now()->subDays(10),
    ]);
    Order::factory()->create([
        'order_number' => 'ORD-ADMIN-RECENT-DATE',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    Order::factory()->create([
        'order_number' => 'ORD-ADMIN-FUTURE-DATE',
        'created_at' => now()->addDay(),
        'updated_at' => now()->addDay(),
    ]);

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->call('applyFilters', '', '', now()->toDateString())
        ->assertHasNoErrors()
        ->assertSee('ORD-ADMIN-OLD-DATE')
        ->assertSee('ORD-ADMIN-RECENT-DATE')
        ->assertDontSee('ORD-ADMIN-FUTURE-DATE');

    Livewire::withQueryParams([
        'from' => now()->toDateString(),
        'to' => now()->subDay()->toDateString(),
    ])
        ->actingAs($admin, 'admin')
        ->test(Index::class)
        ->assertSet('dateFrom', '')
        ->assertSet('dateTo', '')
        ->assertSee('ORD-ADMIN-OLD-DATE')
        ->assertSee('ORD-ADMIN-RECENT-DATE')
        ->assertSee('ORD-ADMIN-FUTURE-DATE');
});

it('does not expose order status or amount mutation routes', function () {
    $admin = User::factory()->admin()->create();
    $order = Order::factory()->for(User::factory()->create())->create();

    $this->actingAs($admin, 'admin')
        ->post(route('dashboard.orders.show', $order), ['status' => 'paid', 'total_amount' => 1])
        ->assertMethodNotAllowed();

    expect($order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($order->fresh()->total_amount)->not->toBe(1);
});

it('lets an admin cancel an eligible pending order from the dashboard', function () {
    $admin = User::factory()->admin()->create();
    $order = Order::factory()->for(User::factory()->create())->create();

    Livewire::actingAs($admin, 'admin')
        ->test(Actions::class, ['orderId' => $order->id, 'context' => 'dashboard'])
        ->call('cancel')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.orders.show', $order));

    expect(session()->has('toast'))->toBeTrue()
        ->and($order->fresh()->status)->toBe(OrderStatus::Cancelled);
});

it('blocks admin cancellation when payment state is uncertain or paid', function (OrderStatus $orderStatus, PaymentStatus $paymentStatus, PaymentAttemptStatus $attemptStatus) {
    $admin = User::factory()->admin()->create();
    $order = Order::factory()->for(User::factory()->create())->create(['status' => $orderStatus]);
    OrderTestHelpers::attachPaymentAttempt($order, $paymentStatus, $attemptStatus);

    Livewire::actingAs($admin, 'admin')
        ->test(Actions::class, ['orderId' => $order->id, 'context' => 'dashboard'])
        ->call('cancel')
        ->assertHasErrors('order')
        ->assertDispatched('toast');

    expect($order->fresh()->status)->toBe($orderStatus);
})->with([
    'processing attempt' => [OrderStatus::Pending, PaymentStatus::Processing, PaymentAttemptStatus::Processing],
    'pending attempt' => [OrderStatus::Pending, PaymentStatus::Pending, PaymentAttemptStatus::Pending],
    'paid order' => [OrderStatus::Paid, PaymentStatus::Succeeded, PaymentAttemptStatus::Succeeded],
]);

it('lets an admin delete cancelled orders while preserving financial records', function () {
    $admin = User::factory()->admin()->create();
    $order = Order::factory()->for(User::factory()->create())->create([
        'order_number' => 'ORD-ADMIN-DELETE',
        'status' => OrderStatus::Cancelled,
    ]);
    [
        'payment' => $payment,
        'attempt' => $attempt,
        'refund' => $refund,
        'webhookEvent' => $webhookEvent,
    ] = OrderTestHelpers::attachFinancialHistory($order);

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->call('deleteOrder', $order->id)
        ->assertHasNoErrors()
        ->assertDispatched('toast')
        ->assertDontSee('ORD-ADMIN-DELETE');

    $this->assertSoftDeleted('orders', ['id' => $order->id]);
    $this->assertDatabaseHas('payments', ['id' => $payment->id]);
    $this->assertDatabaseHas('payment_attempts', ['id' => $attempt->id]);
    $this->assertDatabaseHas('refunds', ['id' => $refund->id]);
    $this->assertDatabaseHas('webhook_events', ['id' => $webhookEvent->id]);
});

it('does not offer or allow admin deletion of cancelled orders with unsafe payment state', function () {
    $admin = User::factory()->admin()->create();
    $order = Order::factory()->for(User::factory()->create())->create([
        'order_number' => 'ORD-ADMIN-UNSAFE-DELETE',
        'status' => OrderStatus::Cancelled,
    ]);
    OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Succeeded, PaymentAttemptStatus::Succeeded);

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->assertSee('aria-label="لا يمكن حذف الطلب '.$order->order_number, false)
        ->assertDontSee('aria-label="حذف الطلب '.$order->order_number.'"', false)
        ->call('deleteOrder', $order->id)
        ->assertHasErrors('order')
        ->assertDispatched('toast');

    expect($order->fresh()->trashed())->toBeFalse();
});

it('blocks admin deletion of non-cancelled orders', function () {
    $admin = User::factory()->admin()->create();
    $pending = Order::factory()->for(User::factory()->create())->create();
    $paid = Order::factory()->for(User::factory()->create())->create(['status' => OrderStatus::Paid]);

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->call('deleteOrder', $pending->id)
        ->assertForbidden();

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->call('deleteOrder', $paid->id)
        ->assertForbidden();

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->call('deleteOrder', 'not-a-ulid')
        ->assertHasErrors('orderId');

    expect($pending->fresh()->trashed())->toBeFalse()
        ->and($paid->fresh()->trashed())->toBeFalse();
});

it('forbids non-admin dashboard order cancellation and deletion', function () {
    $customer = User::factory()->create();
    $pending = Order::factory()->for($customer)->create();
    $cancelled = Order::factory()->for($customer)->create(['status' => OrderStatus::Cancelled]);

    Livewire::actingAs($customer, 'admin')
        ->test(Index::class)
        ->assertForbidden();

    Livewire::actingAs($customer, 'admin')
        ->test(Actions::class, ['orderId' => $pending->id, 'context' => 'dashboard'])
        ->assertStatus(403);

    Livewire::actingAs($customer, 'admin')
        ->test(Actions::class, ['orderId' => $cancelled->id, 'context' => 'dashboard'])
        ->assertStatus(403);

    expect($pending->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($cancelled->fresh()->trashed())->toBeFalse();
});

it('excludes soft deleted orders from active admin listings and shows them in the deleted tab', function () {
    $admin = User::factory()->admin()->create();
    $active = Order::factory()->for(User::factory()->create())->create(['order_number' => 'ORD-ADMIN-ACTIVE']);
    $order = Order::factory()->for(User::factory()->create())->create([
        'order_number' => 'ORD-ADMIN-SOFT-DELETED',
        'status' => OrderStatus::Cancelled,
    ]);
    $order->delete();

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->assertSee('ORD-ADMIN-ACTIVE')
        ->assertDontSee('ORD-ADMIN-SOFT-DELETED');

    Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(Index::class)
        ->assertSee('ORD-ADMIN-SOFT-DELETED')
        ->assertSee('تاريخ الحذف')
        ->assertDontSee('ORD-ADMIN-ACTIVE');

    Livewire::withQueryParams(['tab' => 'invalid'])
        ->actingAs($admin, 'admin')
        ->test(Index::class)
        ->assertSet('tab', 'orders')
        ->assertDontSee('ORD-ADMIN-SOFT-DELETED');

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.orders.show', $order))
        ->assertNotFound();

    expect($active->fresh())->not->toBeNull();
});

it('resets dashboard order pagination when switching between active and deleted tabs', function () {
    $admin = User::factory()->admin()->create();
    Order::factory()->count(11)->create();

    $component = Livewire::actingAs($admin, 'admin')->test(Index::class)
        ->call('nextPage');

    expect($component->instance()->orders->currentPage())->toBe(2);

    $component->set('tab', 'deleted')
        ->assertSee('لا توجد طلبات محذوفة');

    expect($component->instance()->orders->currentPage())->toBe(1)
        ->and($component->instance()->orders->total())->toBe(0);
});

it('permanently deletes a cancelled order with its active and trashed item snapshots', function () {
    $admin = User::factory()->admin()->create();
    $order = Order::factory()->for(User::factory()->create())->create([
        'order_number' => 'ORD-FORCE-DELETE',
        'status' => OrderStatus::Cancelled,
    ]);
    $activeItem = OrderTestHelpers::createOrderItem($order);
    $deletedItem = OrderTestHelpers::createOrderItem($order);
    $deletedItem->delete();
    $order->delete();

    Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(Index::class)
        ->assertSee('ORD-FORCE-DELETE')
        ->assertSee('aria-label="حذف الطلب ORD-FORCE-DELETE نهائياً"', false)
        ->call('forceDeleteOrder', $order->id)
        ->assertHasNoErrors()
        ->assertDispatched('toast')
        ->assertDontSee('ORD-FORCE-DELETE');

    expect(Order::withTrashed()->whereKey($order->id)->exists())->toBeFalse();
    $this->assertDatabaseMissing('orders', ['id' => $order->id]);
    $this->assertDatabaseMissing('order_items', ['id' => $activeItem->id]);
    $this->assertDatabaseMissing('order_items', ['id' => $deletedItem->id]);
});

it('restores a deleted cancelled order from the dashboard deleted tab and notifies admins', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $order = Order::factory()->for(User::factory()->create())->create([
        'order_number' => 'ORD-RESTORE-UI',
        'status' => OrderStatus::Cancelled,
    ]);
    $order->delete();

    Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(Index::class)
        ->assertSee('ORD-RESTORE-UI')
        ->assertSee('aria-label="استعادة الطلب ORD-RESTORE-UI"', false)
        ->call('restoreOrder', $order->id)
        ->assertHasNoErrors()
        ->assertDispatched('toast')
        ->assertDontSee('ORD-RESTORE-UI');

    expect($order->fresh()->trashed())->toBeFalse();

    Notification::assertSentTo($admin, OrderActivityNotification::class, function ($notification) use ($order): bool {
        return $notification->operation === 'restored'
            && $notification->orderId === $order->id;
    });
});

it('blocks permanent deletion when deleted orders have payments including soft-deleted payments', function () {
    $admin = User::factory()->admin()->create();

    $withPayment = Order::factory()->for(User::factory()->create())->create([
        'order_number' => 'ORD-BLOCK-PAYMENT',
        'status' => OrderStatus::Cancelled,
    ]);
    $paymentItem = OrderTestHelpers::createOrderItem($withPayment);
    OrderTestHelpers::attachPaymentAttempt($withPayment);
    $withPayment->delete();

    $withDeletedPayment = Order::factory()->for(User::factory()->create())->create([
        'order_number' => 'ORD-BLOCK-SOFT-PAYMENT',
        'status' => OrderStatus::Cancelled,
    ]);
    $deletedPaymentItem = OrderTestHelpers::createOrderItem($withDeletedPayment);
    $payment = OrderTestHelpers::attachPaymentAttempt($withDeletedPayment)['payment'];
    $payment->delete();
    $withDeletedPayment->delete();

    foreach ([$withPayment, $withDeletedPayment] as $order) {
        Livewire::withQueryParams(['tab' => 'deleted'])
            ->actingAs($admin, 'admin')
            ->test(Index::class)
            ->assertSee('لا يمكن الحذف النهائي للطلب '.$order->order_number.' لوجود سجلات دفع محفوظة', false)
            ->assertSee('aria-disabled="true"', false)
            ->call('forceDeleteOrder', $order->id)
            ->assertHasErrors('order')
            ->assertDispatched('toast');

        expect(Order::withTrashed()->whereKey($order->id)->exists())->toBeTrue();
    }

    $this->assertDatabaseHas('order_items', ['id' => $paymentItem->id, 'deleted_at' => null]);
    $this->assertDatabaseHas('order_items', ['id' => $deletedPaymentItem->id, 'deleted_at' => null]);
    $this->assertDatabaseHas('payments', ['order_id' => $withPayment->id, 'deleted_at' => null]);
    $this->assertDatabaseHas('payments', ['order_id' => $withDeletedPayment->id]);
});

it('requires an administrator and an eligible deleted order for permanent deletion', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create();

    $active = Order::factory()->for($customer)->create(['status' => OrderStatus::Cancelled]);
    $eligible = Order::factory()->for($customer)->create(['status' => OrderStatus::Cancelled]);
    $eligible->delete();
    $paidDeleted = Order::factory()->for($customer)->create(['status' => OrderStatus::Paid]);
    $paidDeleted->delete();

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->call('forceDeleteOrder', $active->id)
        ->assertStatus(404);

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->call('forceDeleteOrder', 'not-a-ulid')
        ->assertHasErrors('orderId');

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->call('forceDeleteOrder', $paidDeleted->id)
        ->assertForbidden();

    expect(fn () => app(ForceDeleteOrderService::class)->handle($eligible, $customer))
        ->toThrow(AuthorizationException::class);

    expect($active->fresh())->not->toBeNull()
        ->and($eligible->fresh())->not->toBeNull()
        ->and($paidDeleted->fresh())->not->toBeNull()
        ->and(Order::onlyTrashed()->whereKey($eligible->id)->exists())->toBeTrue();
});

it('renders custom date pickers with linked bounds in a responsive filter layout', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin, 'admin')->get(route('dashboard.orders.index'));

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

it('uses direct livewire action bindings in row confirmation dialogs', function () {
    $admin = User::factory()->admin()->create();
    $order = Order::factory()->for(User::factory()->create())->create([
        'order_number' => 'ORD-CONFIRM-DIRECT',
        'status' => OrderStatus::Cancelled,
    ]);

    $component = Livewire::actingAs($admin, 'admin')->test(Index::class)
        ->assertSee('wire:click="deleteOrder(\''.$order->id.'\')"', false)
        ->assertSee('wire:loading.remove.inline-flex', false)
        ->assertSee('wire:loading.inline-flex', false)
        ->assertDontSee('$wire.deleteOrder', false)
        ->assertDontSee('$wire.forceDeleteOrder', false);

    $order->delete();

    Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(Index::class)
        ->assertSee('wire:click="forceDeleteOrder(\''.$order->id.'\')"', false)
        ->assertDontSee('$wire.deleteOrder', false)
        ->assertDontSee('$wire.forceDeleteOrder', false);
});

it('renders an icon-only view action in the dashboard orders table', function () {
    $admin = User::factory()->admin()->create();
    $order = Order::factory()->for(User::factory()->create())->create(['order_number' => 'ORD-EYE-ONLY']);
    $cancelled = Order::factory()->for(User::factory()->create())->create([
        'order_number' => 'ORD-DELETE-ICON',
        'status' => OrderStatus::Cancelled,
    ]);

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->assertSee('aria-label="عرض تفاصيل الطلب '.$order->order_number.'"', false)
        ->assertSee('title="عرض التفاصيل"', false)
        ->assertSee(route('dashboard.orders.show', $order), false)
        ->assertSee('aria-label="حذف الطلب '.$cancelled->order_number.'"', false)
        ->assertSee('title="حذف الطلب"', false)
        ->assertDontSee('aria-label="حذف الطلب '.$order->order_number.'"', false)
        ->assertDontSee('hover:bg-primary/10', false);
});
