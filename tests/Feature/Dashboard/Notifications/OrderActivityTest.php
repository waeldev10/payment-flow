<?php

use App\Enums\OrderStatus;
use App\Livewire\Orders\Actions;
use App\Models\Order;
use App\Models\User;
use App\Notifications\NotificationDestination;
use App\Notifications\OrderActivityNotification;
use App\Notifications\OrderStatusChangedNotification;
use App\Observers\OrderObserver;
use App\Services\Orders\ForceDeleteOrderService;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

it('notifies only active administrators when a new order is created', function () {
    $admin = User::factory()->admin()->create();
    $deletedAdmin = User::factory()->admin()->create();
    $deletedAdmin->delete();
    $customer = User::factory()->create(['name' => 'Buyer Name']);

    Notification::fake();

    $order = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-NOTIFY-CREATED',
        'customer_email' => 'buyer@example.com',
    ]);

    Notification::assertSentToTimes($admin, OrderActivityNotification::class, 1);
    Notification::assertSentTo($admin, OrderActivityNotification::class, function (OrderActivityNotification $notification) use ($order): bool {
        $payload = $notification->toArray(User::query()->where('role', 'admin')->firstOrFail());

        return $notification->orderId === $order->id
            && $notification->orderNumber === 'ORD-NOTIFY-CREATED'
            && $notification->operation === 'created'
            && $notification->eventId === $order->id
            && $payload['route'] === 'dashboard.orders.show'
            && $payload['route_parameters'] === ['order' => $order->id]
            && $payload['customer_name'] === 'Buyer Name'
            && $payload['customer_email'] === 'buyer@example.com'
            && ! array_key_exists('user', $payload)
            && ! array_key_exists('email', $payload);
    });
    Notification::assertNotSentTo($deletedAdmin, OrderActivityNotification::class);
    Notification::assertNotSentTo($customer, OrderActivityNotification::class);
});

it('notifies administrators and the customer when an administrator cancels an order', function () {
    $admin = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();
    $customer = User::factory()->create(['name' => 'Dana']);
    $order = Order::factory()->for($customer)->create(['order_number' => 'ORD-NOTIFY-CANCEL']);

    Notification::fake();

    Livewire::actingAs($admin, 'admin')
        ->test(Actions::class, ['orderId' => $order->id, 'context' => 'dashboard'])
        ->call('cancel')
        ->assertHasNoErrors();

    Notification::assertSentToTimes($admin, OrderActivityNotification::class, 1);
    Notification::assertSentToTimes($otherAdmin, OrderActivityNotification::class, 1);
    Notification::assertSentTo($admin, OrderActivityNotification::class, function (OrderActivityNotification $notification) use ($order): bool {
        $payload = $notification->toArray($order->user);

        return $notification->operation === 'cancelled'
            && $notification->orderNumber === 'ORD-NOTIFY-CANCEL'
            && $payload['route'] === 'dashboard.orders.show'
            && $payload['route_parameters'] === ['order' => $order->id];
    });
    Notification::assertSentToTimes($customer, OrderStatusChangedNotification::class, 1);
    Notification::assertSentTo($customer, OrderStatusChangedNotification::class, function (OrderStatusChangedNotification $notification) use ($order, $customer): bool {
        $payload = $notification->toArray($customer);

        return $notification->orderId === $order->id
            && $notification->orderNumber === 'ORD-NOTIFY-CANCEL'
            && $notification->status === OrderStatus::Cancelled
            && $payload['route'] === 'orders.show'
            && $payload['route_parameters'] === ['order' => $order->id];
    });
    Notification::assertNotSentTo($customer, OrderActivityNotification::class);
});

it('notifies administrators but not the customer when a customer cancels their own order', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['order_number' => 'ORD-SELF-CANCEL']);

    Notification::fake();

    Livewire::actingAs($customer, 'web')
        ->test(Actions::class, ['orderId' => $order->id, 'context' => 'storefront'])
        ->call('cancel')
        ->assertHasNoErrors();

    Notification::assertSentToTimes($admin, OrderActivityNotification::class, 1);
    Notification::assertNotSentTo($customer, OrderStatusChangedNotification::class);
    Notification::assertNotSentTo($customer, OrderActivityNotification::class);
});

it('notifies administrators when an order is soft deleted with a deleted-tab destination', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create(['name' => 'Omar']);
    $order = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-NOTIFY-SOFT-DELETE',
        'status' => OrderStatus::Cancelled,
    ]);

    Notification::fake();

    $order->delete();

    Notification::assertSentToTimes($admin, OrderActivityNotification::class, 1);
    Notification::assertSentTo($admin, OrderActivityNotification::class, function (OrderActivityNotification $notification) use ($order, $admin): bool {
        $payload = $notification->toArray($admin);

        return $notification->operation === 'soft_delete'
            && $notification->orderId === $order->id
            && $notification->orderNumber === 'ORD-NOTIFY-SOFT-DELETE'
            && $payload['route'] === 'dashboard.orders.index'
            && $payload['route_parameters'] === ['tab' => 'deleted'];
    });
});

it('deduplicates repeated notifications for the same soft deletion', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-NOTIFY-DEDUPE',
        'status' => OrderStatus::Cancelled,
    ]);

    $order->delete();

    expect(
        $admin->notifications()
            ->where('type', OrderActivityNotification::class)
            ->where('data->operation', 'soft_delete')
            ->count()
    )->toBe(1);

    Notification::fake();

    app(OrderObserver::class)->deleted($order);

    Notification::assertNothingSent();
});

it('notifies administrators when an order is permanently deleted', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create(['name' => 'Mona']);
    $order = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-NOTIFY-FORCE-DELETE',
        'status' => OrderStatus::Cancelled,
    ]);
    $order->delete();

    Notification::fake();

    app(ForceDeleteOrderService::class)->handle($order, $admin);

    Notification::assertSentToTimes($admin, OrderActivityNotification::class, 1);
    Notification::assertSentTo($admin, OrderActivityNotification::class, function (OrderActivityNotification $notification) use ($admin, $order): bool {
        $payload = $notification->toArray($admin);

        return $notification->operation === 'permanent_delete'
            && $notification->orderId === $order->id
            && $notification->orderNumber === 'ORD-NOTIFY-FORCE-DELETE'
            && $payload['customer_name'] === 'Mona'
            && $payload['route'] === 'dashboard.orders.index'
            && $payload['route_parameters'] === [];
    });
    Notification::assertNotSentTo($customer, OrderStatusChangedNotification::class);
});

it('resolves only permitted order notification destinations', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create();
    $orderId = (string) $customer->id;

    expect(NotificationDestination::resolve([
        'route' => 'dashboard.orders.show',
        'route_parameters' => ['order' => $orderId],
    ], $admin, 'admin'))->toBe('/dashboard/orders/'.$orderId)
        ->and(NotificationDestination::resolve([
            'route' => 'dashboard.orders.show',
            'route_parameters' => ['order' => $orderId],
        ], $customer, 'web'))->toBeNull()
        ->and(NotificationDestination::resolve([
            'route' => 'dashboard.orders.show',
            'route_parameters' => ['order' => $orderId],
        ], $admin, 'web'))->toBeNull()
        ->and(NotificationDestination::resolve([
            'route' => 'orders.show',
            'route_parameters' => ['order' => $orderId],
        ], $customer, 'web'))->toBe('/orders/'.$orderId)
        ->and(NotificationDestination::resolve([
            'route' => 'dashboard.orders.index',
        ], $customer, 'web'))->toBeNull()
        ->and(NotificationDestination::resolve([
            'route' => 'missing.route',
        ], $admin, 'admin'))->toBeNull();
});
