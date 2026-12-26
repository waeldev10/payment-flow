<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Livewire\Orders\Actions;
use App\Models\Order;
use App\Models\Refund;
use App\Models\User;
use Livewire\Livewire;
use Tests\Support\OrderTestHelpers;

it('lets a customer cancel an eligible pending order', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create();

    Livewire::actingAs($customer, 'web')
        ->test(Actions::class, ['orderId' => $order->id, 'context' => 'storefront'])
        ->call('cancel')
        ->assertHasNoErrors()
        ->assertRedirect(route('orders.show', $order));

    expect(session()->has('toast'))->toBeTrue()
        ->and($order->fresh()->status)->toBe(OrderStatus::Cancelled);
});

it('uses direct livewire action bindings in the storefront confirmation dialog', function () {
    $customer = User::factory()->create();
    $pending = Order::factory()->for($customer)->create(['order_number' => 'ORD-SHOP-CONFIRM-CANCEL']);
    $cancelled = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-SHOP-CONFIRM-DELETE',
        'status' => OrderStatus::Cancelled,
    ]);

    $this->actingAs($customer, 'web');

    $this->get(route('orders.show', $pending))
        ->assertOk()
        ->assertSee('wire:click="cancel"', false)
        ->assertSee('wire:loading.remove.inline-flex', false)
        ->assertSee('wire:loading.inline-flex', false)
        ->assertDontSee('$wire.cancel(', false);

    $this->get(route('orders.show', $cancelled))
        ->assertOk()
        ->assertSee('wire:click="delete"', false)
        ->assertSee('wire:loading.remove.inline-flex', false)
        ->assertSee('wire:loading.inline-flex', false)
        ->assertDontSee('$wire.delete(', false);
});

it('renders the order action livewire root metadata on the root element', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create();

    $content = $this->actingAs($customer, 'web')
        ->get(route('orders.show', $order))
        ->assertOk()
        ->getContent();

    expect($content)->not->toMatch('/<path[^>]*wire:snapshot=/')
        ->and($content)->toMatch('/<div[^>]*wire:snapshot="[^"]*"[^>]*wire:name="orders\.actions"[^>]*>/s');
});

it('allows cancelling when the only payment attempt reached a safe terminal state', function (PaymentStatus $paymentStatus, PaymentAttemptStatus $attemptStatus) {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create();
    OrderTestHelpers::attachPaymentAttempt($order, $paymentStatus, $attemptStatus);

    Livewire::actingAs($customer, 'web')
        ->test(Actions::class, ['orderId' => $order->id, 'context' => 'storefront'])
        ->call('cancel')
        ->assertHasNoErrors();

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled);
})->with([
    'failed' => [PaymentStatus::Failed, PaymentAttemptStatus::Failed],
    'cancelled' => [PaymentStatus::Cancelled, PaymentAttemptStatus::Cancelled],
    'expired' => [PaymentStatus::Expired, PaymentAttemptStatus::Expired],
]);

it('blocks cancellation while a payment or attempt is unresolved, successful, or refunded', function (PaymentStatus $paymentStatus, PaymentAttemptStatus $attemptStatus) {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create();
    OrderTestHelpers::attachPaymentAttempt($order, $paymentStatus, $attemptStatus);

    Livewire::actingAs($customer, 'web')
        ->test(Actions::class, ['orderId' => $order->id, 'context' => 'storefront'])
        ->call('cancel')
        ->assertHasErrors('order')
        ->assertDispatched('toast');

    expect($order->fresh()->status)->toBe(OrderStatus::Pending);
})->with([
    'pending attempt' => [PaymentStatus::Pending, PaymentAttemptStatus::Pending],
    'processing attempt' => [PaymentStatus::Processing, PaymentAttemptStatus::Processing],
    'processing payment' => [PaymentStatus::Processing, PaymentAttemptStatus::Pending],
    'succeeded attempt' => [PaymentStatus::Succeeded, PaymentAttemptStatus::Succeeded],
    'succeeded payment' => [PaymentStatus::Succeeded, PaymentAttemptStatus::Failed],
    'partially refunded payment' => [PaymentStatus::PartiallyRefunded, PaymentAttemptStatus::Failed],
    'refunded payment' => [PaymentStatus::Refunded, PaymentAttemptStatus::Failed],
]);

it('still blocks cancellation when an unresolved payment attempt was soft deleted', function (PaymentStatus $paymentStatus, PaymentAttemptStatus $attemptStatus) {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create();
    $attempt = OrderTestHelpers::attachPaymentAttempt($order, $paymentStatus, $attemptStatus)['attempt'];
    $attempt->delete();

    Livewire::actingAs($customer, 'web')
        ->test(Actions::class, ['orderId' => $order->id, 'context' => 'storefront'])
        ->call('cancel')
        ->assertHasErrors('order');

    expect($order->fresh()->status)->toBe(OrderStatus::Pending);
})->with([
    'pending attempt' => [PaymentStatus::Pending, PaymentAttemptStatus::Pending],
    'processing attempt' => [PaymentStatus::Pending, PaymentAttemptStatus::Processing],
    'succeeded attempt' => [PaymentStatus::Failed, PaymentAttemptStatus::Succeeded],
]);

it('never treats a paid, partially refunded, or refunded order as an ordinary cancellation', function (OrderStatus $status) {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['status' => $status]);

    Livewire::actingAs($customer, 'web')
        ->test(Actions::class, ['orderId' => $order->id, 'context' => 'storefront'])
        ->call('cancel')
        ->assertHasErrors('order');

    expect($order->fresh()->status)->toBe($status);
})->with([
    'paid' => [OrderStatus::Paid],
    'partially refunded' => [OrderStatus::PartiallyRefunded],
    'refunded' => [OrderStatus::Refunded],
]);

it('prevents a customer from cancelling, deleting, or viewing another customer order', function () {
    $customer = User::factory()->create();
    $other = User::factory()->create();
    $otherOrder = Order::factory()->for($other)->create();

    Livewire::actingAs($customer, 'web')
        ->test(Actions::class, ['orderId' => $otherOrder->id, 'context' => 'storefront'])
        ->assertStatus(404);

    $this->actingAs($customer, 'web')
        ->get(route('orders.show', $otherOrder))
        ->assertNotFound();

    expect($otherOrder->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($otherOrder->fresh()->trashed())->toBeFalse();
});

it('lets a customer delete a cancelled order while keeping financial records intact', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create();
    [
        'payment' => $payment,
        'attempt' => $attempt,
        'refund' => $refund,
        'webhookEvent' => $webhookEvent,
    ] = OrderTestHelpers::attachFinancialHistory($order);
    OrderTestHelpers::createOrderItem($order);

    Livewire::actingAs($customer, 'web')
        ->test(Actions::class, ['orderId' => $order->id, 'context' => 'storefront'])
        ->call('cancel')
        ->assertHasNoErrors();

    Livewire::actingAs($customer, 'web')
        ->test(Actions::class, ['orderId' => $order->id, 'context' => 'storefront'])
        ->call('delete')
        ->assertHasNoErrors()
        ->assertRedirect(route('orders.index'));

    $this->assertSoftDeleted('orders', ['id' => $order->id]);
    $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'deleted_at' => null]);
    $this->assertDatabaseHas('payments', ['id' => $payment->id]);
    $this->assertDatabaseHas('payment_attempts', ['id' => $attempt->id]);
    $this->assertDatabaseHas('refunds', ['id' => $refund->id]);
    $this->assertDatabaseHas('webhook_events', ['id' => $webhookEvent->id]);
});

it('blocks deleting cancelled orders with unsafe payment states', function (PaymentStatus $paymentStatus, PaymentAttemptStatus $attemptStatus) {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['status' => OrderStatus::Cancelled]);
    OrderTestHelpers::attachPaymentAttempt($order, $paymentStatus, $attemptStatus);

    Livewire::actingAs($customer, 'web')
        ->test(Actions::class, ['orderId' => $order->id, 'context' => 'storefront'])
        ->call('delete')
        ->assertHasErrors('order')
        ->assertDispatched('toast');

    expect($order->fresh()->trashed())->toBeFalse();
})->with([
    'pending attempt' => [PaymentStatus::Pending, PaymentAttemptStatus::Pending],
    'processing payment' => [PaymentStatus::Processing, PaymentAttemptStatus::Processing],
    'processing attempt' => [PaymentStatus::Failed, PaymentAttemptStatus::Processing],
    'succeeded payment' => [PaymentStatus::Succeeded, PaymentAttemptStatus::Failed],
    'partially refunded payment' => [PaymentStatus::PartiallyRefunded, PaymentAttemptStatus::Failed],
    'refunded payment' => [PaymentStatus::Refunded, PaymentAttemptStatus::Failed],
]);

it('blocks deleting cancelled orders when an unsafe attempt or refund was soft deleted', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['status' => OrderStatus::Cancelled]);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Failed, PaymentAttemptStatus::Processing);
    $records['attempt']->delete();

    Livewire::actingAs($customer, 'web')
        ->test(Actions::class, ['orderId' => $order->id, 'context' => 'storefront'])
        ->call('delete')
        ->assertHasErrors('order');

    $refundOrder = Order::factory()->for($customer)->create(['status' => OrderStatus::Cancelled]);
    $refundRecords = OrderTestHelpers::attachPaymentAttempt($refundOrder, PaymentStatus::Failed, PaymentAttemptStatus::Failed);
    $refund = Refund::create([
        'payment_id' => $refundRecords['payment']->getKey(),
        'payment_attempt_id' => $refundRecords['attempt']->getKey(),
        'gateway_refund_id' => 'gw-refund-pending',
        'amount' => $refundOrder->total_amount,
        'currency' => $refundOrder->currency,
        'status' => RefundStatus::Pending,
        'reason' => 'Pending refund',
        'idempotency_key' => 'refund-pending-idem',
    ]);
    $refund->delete();

    Livewire::actingAs($customer, 'web')
        ->test(Actions::class, ['orderId' => $refundOrder->id, 'context' => 'storefront'])
        ->call('delete')
        ->assertHasErrors('order');

    expect($order->fresh()->trashed())->toBeFalse()
        ->and($refundOrder->fresh()->trashed())->toBeFalse();
});

it('blocks deleting orders that are not cancelled', function () {
    $customer = User::factory()->create();
    $pending = Order::factory()->for($customer)->create(['status' => OrderStatus::Pending]);
    $paid = Order::factory()->for($customer)->create(['status' => OrderStatus::Paid]);

    Livewire::actingAs($customer, 'web')
        ->test(Actions::class, ['orderId' => $pending->id, 'context' => 'storefront'])
        ->call('delete')
        ->assertForbidden();

    Livewire::actingAs($customer, 'web')
        ->test(Actions::class, ['orderId' => $paid->id, 'context' => 'storefront'])
        ->call('delete')
        ->assertForbidden();

    expect($pending->fresh()->trashed())->toBeFalse()
        ->and($paid->fresh()->trashed())->toBeFalse();
});
