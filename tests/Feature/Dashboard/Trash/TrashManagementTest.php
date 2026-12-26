<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Livewire\Dashboard\Trash\Index as TrashIndex;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\Product;
use App\Models\User;
use App\Notifications\OrderActivityNotification;
use App\Services\Dashboard\Payments\DeletePaymentGatewayService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\OrderTestHelpers;

it('protects the trash page and explains protected financial records', function () {
    $customer = User::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->get(route('dashboard.trash.index'))->assertRedirect(route('admin.login'));

    $this->actingAs($customer, 'admin')
        ->get(route('dashboard.trash.index'))
        ->assertForbidden();

    Livewire::actingAs($customer, 'admin')
        ->test(TrashIndex::class)
        ->assertForbidden();

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.trash.index'))
        ->assertOk()
        ->assertSee('سلة المحذوفات')
        ->assertSee('المدفوعات ومحاولات الدفع والاستردادات وأحداث الويب هوك سجلات مالية وتشغيلية محفوظة، ولذلك لا تظهر في سلة المحذوفات ولا يمكن حذفها.');
});

it('lists only owned deleted products and filters trash by type, search, and deletion date', function () {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();
    $owner = User::factory()->admin()->create();

    $alpha = Product::factory()->for($owner, 'creator')->create(['name' => 'Alpha Deleted Product']);
    $alpha->delete();
    DB::table('products')->where('id', $alpha->id)->update(['deleted_at' => now()->subDays(5)]);

    $beta = Product::factory()->for($owner, 'creator')->create(['name' => 'Beta Deleted Product']);
    $beta->delete();

    Product::factory()->for($owner, 'creator')->create(['name' => 'Active Product']);
    $hidden = Product::factory()->for($otherAdmin, 'creator')->create(['name' => 'Hidden Other Admin Product']);
    $hidden->delete();

    $deletedUser = User::factory()->create(['name' => 'Deleted Customer']);
    $deletedUser->delete();

    $oldOrder = Order::factory()->for(User::factory()->create())->create([
        'order_number' => 'ORD-TRASH-OLD',
        'status' => OrderStatus::Cancelled,
    ]);
    $oldOrder->delete();
    DB::table('orders')->where('id', $oldOrder->id)->update(['deleted_at' => now()->subDays(5)]);

    $newOrder = Order::factory()->for(User::factory()->create())->create([
        'order_number' => 'ORD-TRASH-NEW',
        'status' => OrderStatus::Cancelled,
    ]);
    $newOrder->delete();

    $gateway = PaymentGateway::query()->create([
        'code' => 'trash-gateway',
        'name' => 'Trash Gateway',
        'is_active' => false,
        'supported_currencies' => ['USD'],
        'settings' => null,
    ]);
    $gateway->delete();

    $component = Livewire::actingAs($owner, 'admin')->test(TrashIndex::class)
        ->assertSee('Alpha Deleted Product')
        ->assertSee('Beta Deleted Product')
        ->assertDontSee('Active Product')
        ->assertDontSee('Hidden Other Admin Product');

    expect($component->instance()->data['counts'])->toBe([
        'users' => 1,
        'products' => 2,
        'orders' => 2,
        'gateways' => 1,
    ]);

    $component->set('search', 'Alpha')
        ->assertSee('Alpha Deleted Product')
        ->assertDontSee('Beta Deleted Product')
        ->call('clearFilters')
        ->set('type', 'orders')
        ->assertSee('ORD-TRASH-OLD')
        ->assertSee('ORD-TRASH-NEW')
        ->call('applyFilters', now()->subDay()->toDateString(), now()->toDateString())
        ->assertSee('ORD-TRASH-NEW')
        ->assertDontSee('ORD-TRASH-OLD')
        ->call('applyFilters', now()->toDateString(), now()->subDays(2)->toDateString())
        ->assertHasErrors('dateTo')
        ->set('type', 'users')
        ->assertSee('Deleted Customer')
        ->set('type', 'gateways')
        ->assertSee('Trash Gateway');
});

it('restores users, products, orders, and gateways from trash', function () {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $product = Product::factory()->for($admin, 'creator')->create(['name' => 'Restore Me Product']);
    $product->delete();
    $user = User::factory()->create(['name' => 'Restore Me User']);
    $user->delete();
    $order = Order::factory()->for(User::factory()->create())->create([
        'order_number' => 'ORD-RESTORE-FROM-TRASH',
        'status' => OrderStatus::Cancelled,
    ]);
    $order->delete();
    $gateway = PaymentGateway::query()->create([
        'code' => 'restore-gateway',
        'name' => 'Restore Gateway',
        'is_active' => true,
        'supported_currencies' => ['USD'],
        'settings' => null,
    ]);
    app(DeletePaymentGatewayService::class)->handle($gateway, $admin);

    Livewire::actingAs($admin, 'admin')
        ->test(TrashIndex::class)
        ->call('runAction', 'restore', 'products', $product->id)
        ->assertDispatched('toast')
        ->call('runAction', 'restore', 'users', $user->id)
        ->assertDispatched('toast')
        ->call('runAction', 'restore', 'orders', $order->id)
        ->assertDispatched('toast')
        ->call('runAction', 'restore', 'gateways', $gateway->id)
        ->assertDispatched('toast');

    expect($product->fresh()->trashed())->toBeFalse()
        ->and($user->fresh()->trashed())->toBeFalse()
        ->and($order->fresh()->trashed())->toBeFalse()
        ->and(PaymentGateway::query()->find($gateway->id)->trashed())->toBeFalse()
        ->and(PaymentGateway::query()->find($gateway->id)->is_active)->toBeFalse();

    Notification::assertSentTo($admin, OrderActivityNotification::class, function (OrderActivityNotification $notification) use ($order, $admin): bool {
        $payload = $notification->toArray($admin);

        return $notification->operation === 'restored'
            && $notification->orderId === $order->id
            && $notification->orderNumber === 'ORD-RESTORE-FROM-TRASH'
            && $payload['route'] === 'dashboard.orders.show'
            && $payload['route_parameters'] === ['order' => $order->id];
    });
});

it('permanently deletes eligible trashed users, products, orders, and gateways', function () {
    Storage::fake('public');
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $deletedAdmin = User::factory()->admin()->create();
    $deletedAdmin->delete();

    $user = User::factory()->create();
    $user->delete();

    $imagePath = UploadedFile::fake()->create('trash-product.jpg', 10, 'image/jpeg')->storePublicly('products', 'public');
    $product = Product::factory()->for($admin, 'creator')->create(['name' => 'Permanent Product', 'image' => $imagePath]);
    $product->delete();

    $order = Order::factory()->for(User::factory()->create())->create([
        'order_number' => 'ORD-PERMANENT-TRASH',
        'status' => OrderStatus::Cancelled,
    ]);
    $item = OrderTestHelpers::createOrderItem($order);
    $order->delete();

    $gateway = PaymentGateway::query()->create([
        'code' => 'permanent-gateway',
        'name' => 'Permanent Gateway',
        'is_active' => false,
        'supported_currencies' => ['USD'],
        'settings' => null,
    ]);
    app(DeletePaymentGatewayService::class)->handle($gateway, $admin);

    Livewire::actingAs($admin, 'admin')
        ->test(TrashIndex::class)
        ->call('runAction', 'force-delete', 'products', $product->id)
        ->assertDispatched('toast')
        ->call('runAction', 'force-delete', 'users', $user->id)
        ->assertDispatched('toast')
        ->call('runAction', 'force-delete', 'users', $deletedAdmin->id)
        ->assertDispatched('toast')
        ->call('runAction', 'force-delete', 'orders', $order->id)
        ->assertDispatched('toast')
        ->call('runAction', 'force-delete', 'gateways', $gateway->id)
        ->assertDispatched('toast');

    expect(Product::withTrashed()->whereKey($product->id)->exists())->toBeFalse()
        ->and(User::withTrashed()->whereKey($user->id)->exists())->toBeFalse()
        ->and(User::withTrashed()->whereKey($deletedAdmin->id)->exists())->toBeFalse()
        ->and(Order::withTrashed()->whereKey($order->id)->exists())->toBeFalse()
        ->and(PaymentGateway::withTrashed()->whereKey($gateway->id)->exists())->toBeFalse()
        ->and(Storage::disk('public')->exists($imagePath))->toBeFalse();

    $this->assertDatabaseMissing('order_items', ['id' => $item->id]);
});

it('blocks permanent deletion when trashed records still have protected relations', function () {
    Notification::fake();

    $admin = User::factory()->admin()->create();

    $order = Order::factory()->for(User::factory()->create())->create([
        'order_number' => 'ORD-BLOCKED-TRASH',
        'status' => OrderStatus::Cancelled,
    ]);
    $item = OrderTestHelpers::createOrderItem($order);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Failed, PaymentAttemptStatus::Failed);
    $order->delete();

    $gateway = $records['gateway'];
    $gateway->delete();

    $blockedUser = User::factory()->create();
    Order::factory()->for($blockedUser)->create();
    $blockedUser->delete();

    Livewire::actingAs($admin, 'admin')
        ->test(TrashIndex::class)
        ->call('runAction', 'force-delete', 'orders', $order->id)
        ->assertDispatched('toast')
        ->call('runAction', 'force-delete', 'gateways', $gateway->id)
        ->assertDispatched('toast')
        ->call('runAction', 'force-delete', 'users', $blockedUser->id)
        ->assertDispatched('toast');

    expect(Order::withTrashed()->whereKey($order->id)->exists())->toBeTrue()
        ->and(PaymentGateway::withTrashed()->whereKey($gateway->id)->exists())->toBeTrue()
        ->and(User::withTrashed()->whereKey($blockedUser->id)->exists())->toBeTrue();

    $this->assertDatabaseHas('order_items', ['id' => $item->id]);
});

it('does not expose another administrator product in trash actions', function () {
    Notification::fake();

    $owner = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();
    $otherProduct = Product::factory()->for($otherAdmin, 'creator')->create(['name' => 'Other Admin Deleted']);
    $otherProduct->delete();

    Livewire::actingAs($owner, 'admin')
        ->test(TrashIndex::class)
        ->assertDontSee('Other Admin Deleted')
        ->call('runAction', 'restore', 'products', $otherProduct->id)
        ->assertStatus(404);

    expect($otherProduct->fresh()->trashed())->toBeTrue();
});
