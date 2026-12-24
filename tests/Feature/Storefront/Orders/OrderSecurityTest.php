<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Livewire\Orders\Actions;
use App\Models\Order;
use App\Models\User;
use Livewire\Livewire;
use Tests\Support\OrderTestHelpers;

it('shows only the signed-in customer order details and payments', function () {
    $customer = User::factory()->create();
    $other = User::factory()->create();

    $ownOrder = Order::factory()->for($customer)->create(['order_number' => 'ORD-OWN-DETAILS']);
    $ownPayment = OrderTestHelpers::attachPaymentAttempt($ownOrder, PaymentStatus::Failed, PaymentAttemptStatus::Failed)['payment'];
    OrderTestHelpers::createOrderItem($ownOrder, 'Own Snapshot Product');

    $otherOrder = Order::factory()->for($other)->create(['order_number' => 'ORD-OTHER-DETAILS']);
    $otherPayment = OrderTestHelpers::attachPaymentAttempt($otherOrder)['payment'];

    $this->actingAs($customer, 'web')
        ->get(route('orders.show', $ownOrder))
        ->assertOk()
        ->assertSee('ORD-OWN-DETAILS')
        ->assertSee('Own Snapshot Product')
        ->assertSee($ownPayment->payment_number)
        ->assertSee('إلغاء الطلب')
        ->assertDontSee('ORD-OTHER-DETAILS')
        ->assertDontSee($otherPayment->payment_number);
});

it('returns 404 when a customer requests another customer order or a missing order', function () {
    $customer = User::factory()->create();
    $other = User::factory()->create();
    $otherOrder = Order::factory()->for($other)->create(['order_number' => 'ORD-PRIVATE']);

    $this->actingAs($customer, 'web');

    $this->get(route('orders.show', $otherOrder))->assertNotFound();
    $this->get(route('orders.show', '01ARZ3NDEKTSV4RRFFQ69G5FAV'))->assertNotFound();
});

it('does not expose another customer order through cancellation or deletion', function () {
    $customer = User::factory()->create();
    $other = User::factory()->create();
    $otherOrder = Order::factory()->for($other)->create(['status' => OrderStatus::Cancelled]);

    Livewire::actingAs($customer, 'web')
        ->test(Actions::class, ['orderId' => $otherOrder->id, 'context' => 'storefront'])
        ->assertStatus(404);

    expect($otherOrder->fresh()->trashed())->toBeFalse()
        ->and($otherOrder->fresh()->status)->toBe(OrderStatus::Cancelled);
});

it('shows only the deletion action for a cancelled customer order and hides actions for a paid order', function () {
    $customer = User::factory()->create();
    $cancelled = Order::factory()->for($customer)->create(['status' => OrderStatus::Cancelled]);
    $paid = Order::factory()->for($customer)->create(['status' => OrderStatus::Paid]);

    $this->actingAs($customer, 'web')
        ->get(route('orders.show', $cancelled))
        ->assertOk()
        ->assertSee('حذف الطلب')
        ->assertDontSee('@click="openConfirm(\'cancel\')"', false)
        ->assertDontSee('wire:click="cancel"', false);

    $this->get(route('orders.show', $paid))
        ->assertOk()
        ->assertDontSee('wire:click="cancel"', false)
        ->assertDontSee('wire:click="delete"', false)
        ->assertDontSee('@click="openConfirm(\'cancel\')"', false)
        ->assertDontSee('@click="openConfirm(\'delete\')"', false);
});
