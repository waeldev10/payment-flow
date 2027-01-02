<?php

use App\Data\Payments\WebhookResult;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\WebhookEventStatus;
use App\Livewire\Dashboard\Payments\Index as PaymentIndex;
use App\Livewire\Dashboard\Webhooks\Index as WebhookIndex;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Dashboard\Payments\DeletePaymentService;
use App\Services\Dashboard\Payments\DeleteWebhookEventService;
use App\Services\Dashboard\Payments\ForceDeletePaymentService;
use App\Services\Dashboard\Payments\ForceDeleteWebhookEventService;
use App\Services\Payments\ProcessStripeWebhookService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\OrderTestHelpers;

it('lists only trashed payments in the deleted tab with search and filters', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create(['name' => 'Trash Buyer', 'email' => 'trash-buyer@example.com']);
    $order = Order::factory()->for($customer)->create(['order_number' => 'ORD-TRASH-001']);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Failed, PaymentAttemptStatus::Failed);
    $trashed = $records['payment'];
    $trashed->update(['payment_number' => 'PAY-TRASH-001']);
    $records['attempt']->update(['gateway_reference' => 'ref-trashed-001']);
    $trashed->delete();
    $trashed->forceFill([
        'created_at' => Carbon::parse('2026-02-05 10:00:00'),
        'deleted_at' => Carbon::parse('2026-02-10 12:00:00'),
    ])->save();

    $activeOrder = Order::factory()->create(['order_number' => 'ORD-ACTIVE-002']);
    $activeRecords = OrderTestHelpers::attachPaymentAttempt($activeOrder, PaymentStatus::Succeeded, PaymentAttemptStatus::Succeeded);
    $activeRecords['payment']->update(['payment_number' => 'PAY-ACTIVE-002']);

    $otherOrder = Order::factory()->create(['order_number' => 'ORD-TRASH-003']);
    $otherPayment = Payment::create([
        'order_id' => $otherOrder->getKey(),
        'payment_number' => 'PAY-TRASH-003',
        'amount' => $otherOrder->total_amount,
        'currency' => $otherOrder->currency,
        'status' => PaymentStatus::Pending,
    ]);
    $otherPayment->forceFill(['created_at' => Carbon::parse('2026-03-10 10:00:00')])->save();
    $otherPayment->delete();
    $otherPayment->forceFill(['deleted_at' => Carbon::parse('2026-03-15 12:00:00')])->save();

    expect(Route::has('dashboard.payments.trash'))->toBeFalse();

    Livewire::actingAs($admin, 'admin')
        ->test(PaymentIndex::class)
        ->assertSee('PAY-ACTIVE-002')
        ->assertDontSee('PAY-TRASH-001')
        ->assertDontSee('PAY-TRASH-003');

    Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(PaymentIndex::class)
        ->assertSet('tab', 'deleted')
        ->assertSee('PAY-TRASH-001')
        ->assertSee('PAY-TRASH-003')
        ->assertSee('تاريخ الحذف')
        ->assertDontSee('PAY-ACTIVE-002');

    Livewire::withQueryParams(['tab' => 'invalid'])
        ->actingAs($admin, 'admin')
        ->test(PaymentIndex::class)
        ->assertSet('tab', 'active')
        ->assertSee('PAY-ACTIVE-002')
        ->assertDontSee('PAY-TRASH-001');

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.payments.index', ['tab' => 'deleted']))
        ->assertOk()
        ->assertSee('PAY-TRASH-001')
        ->assertSee('PAY-TRASH-003')
        ->assertDontSee('PAY-ACTIVE-002');

    Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(PaymentIndex::class)
        ->set('search', 'ORD-TRASH-003')
        ->assertSee('PAY-TRASH-003')
        ->assertDontSee('PAY-TRASH-001')
        ->set('search', 'trash-buyer@example.com')
        ->assertSee('PAY-TRASH-001')
        ->assertDontSee('PAY-TRASH-003')
        ->set('search', '')
        ->call('applyFilters', 'failed', '', '', '')
        ->assertSee('PAY-TRASH-001')
        ->assertDontSee('PAY-TRASH-003')
        ->call('applyFilters', '', $records['gateway']->getKey(), '', '')
        ->assertSee('PAY-TRASH-001')
        ->assertDontSee('PAY-TRASH-003')
        ->call('applyFilters', '', '', '2026-02-01', '2026-02-28')
        ->assertSee('PAY-TRASH-001')
        ->assertDontSee('PAY-TRASH-003')
        ->call('clearFilters')
        ->assertSee('PAY-TRASH-001')
        ->assertSee('PAY-TRASH-003');

    Livewire::actingAs(User::factory()->create(), 'admin')
        ->test(PaymentIndex::class)
        ->assertForbidden();

    $this->actingAs(User::factory()->create(), 'admin')
        ->get(route('dashboard.payments.index', ['tab' => 'deleted']))
        ->assertForbidden();
});

it('soft deletes active payments and allows restoring them from the deleted tab', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create();
    $records = OrderTestHelpers::attachFinancialHistory($order);
    $payment = $records['payment'];
    $payment->update(['payment_number' => 'PAY-DELETE-ACTIVE']);

    Livewire::actingAs($admin, 'admin')
        ->test(PaymentIndex::class)
        ->assertSee('PAY-DELETE-ACTIVE')
        ->assertSee('aria-label="حذف الدفعة PAY-DELETE-ACTIVE"', false)
        ->assertSee('await $wire.deletePayment', false)
        ->assertSee('تأكيد حذف الدفعة')
        ->call('deletePayment', 'not-a-ulid')
        ->assertHasErrors('paymentId')
        ->call('deletePayment', $payment->getKey())
        ->assertHasNoErrors()
        ->assertDispatched('toast')
        ->assertDontSee('PAY-DELETE-ACTIVE')
        ->set('tab', 'deleted')
        ->assertSee('PAY-DELETE-ACTIVE');

    expect($payment->fresh()->trashed())->toBeTrue()
        ->and($records['attempt']->fresh()->trashed())->toBeFalse()
        ->and($records['refund']->fresh()->trashed())->toBeFalse();

    Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(PaymentIndex::class)
        ->call('forceDeletePayment', $payment->getKey())
        ->assertHasErrors('payment')
        ->assertDispatched('toast');

    expect(Payment::withTrashed()->whereKey($payment->getKey())->exists())->toBeTrue();

    Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(PaymentIndex::class)
        ->call('restorePayment', $payment->getKey())
        ->assertHasNoErrors()
        ->assertDispatched('toast');

    expect($payment->fresh()->trashed())->toBeFalse();

    expect(fn () => app(DeletePaymentService::class)->handle($payment->fresh(), $customer))
        ->toThrow(AuthorizationException::class);
});

it('allows soft deletion of payments in terminal states and blocks active unresolved operations', function () {
    $admin = User::factory()->admin()->create();
    $order = Order::factory()->create();

    $pending = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Pending, PaymentAttemptStatus::Pending);
    $pending['payment']->update(['payment_number' => 'PAY-DELETE-PENDING']);

    $processing = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $processing['payment']->update(['payment_number' => 'PAY-DELETE-PROCESSING']);

    $failed = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Failed, PaymentAttemptStatus::Failed);
    $failed['payment']->update(['payment_number' => 'PAY-DELETE-FAILED']);

    $succeeded = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Succeeded, PaymentAttemptStatus::Succeeded);
    $succeeded['payment']->update(['payment_number' => 'PAY-DELETE-SUCCEEDED']);

    $expired = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Expired, PaymentAttemptStatus::Expired);
    $expired['payment']->update(['payment_number' => 'PAY-DELETE-EXPIRED']);

    Livewire::actingAs($admin, 'admin')
        ->test(PaymentIndex::class)
        ->assertSee('PAY-DELETE-PENDING')
        ->assertSee('PAY-DELETE-PROCESSING')
        ->assertSee('PAY-DELETE-FAILED')
        ->assertSee('PAY-DELETE-SUCCEEDED')
        ->assertSee('PAY-DELETE-EXPIRED')
        ->assertDontSee('aria-label="حذف الدفعة PAY-DELETE-PENDING"', false)
        ->assertDontSee('aria-label="حذف الدفعة PAY-DELETE-PROCESSING"', false)
        ->assertSee('aria-label="حذف الدفعة PAY-DELETE-FAILED"', false)
        ->assertSee('aria-label="حذف الدفعة PAY-DELETE-SUCCEEDED"', false)
        ->assertSee('aria-label="حذف الدفعة PAY-DELETE-EXPIRED"', false)
        ->call('deletePayment', $pending['payment']->getKey())
        ->assertHasErrors('payment')
        ->assertDispatched('toast')
        ->call('deletePayment', $processing['payment']->getKey())
        ->assertHasErrors('payment')
        ->assertDispatched('toast');

    expect($pending['payment']->fresh()->trashed())->toBeFalse()
        ->and($processing['payment']->fresh()->trashed())->toBeFalse();

    foreach ([$failed, $succeeded, $expired] as $records) {
        expect(app(DeletePaymentService::class)->canDelete($records['payment']->fresh()))->toBeTrue();
    }

    expect(fn () => app(DeletePaymentService::class)->handle($pending['payment']->fresh(), $admin))
        ->toThrow(ValidationException::class);

    expect(fn () => app(DeletePaymentService::class)->handle($processing['payment']->fresh(), $admin))
        ->toThrow(ValidationException::class);

    app(DeletePaymentService::class)->handle($succeeded['payment']->fresh(), $admin);

    expect($succeeded['payment']->fresh()->trashed())->toBeTrue();
});

it('restores and permanently deletes only eligible trashed payments from the deleted tab', function () {
    $admin = User::factory()->admin()->create();
    $order = Order::factory()->create();
    $withHistory = OrderTestHelpers::attachFinancialHistory($order);
    $payment = $withHistory['payment'];
    $payment->update(['payment_number' => 'PAY-HISTORY-001']);
    $payment->delete();

    Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(PaymentIndex::class)
        ->assertSee('PAY-HISTORY-001')
        ->assertSee('aria-disabled="true"', false)
        ->call('forceDeletePayment', $payment->getKey())
        ->assertHasErrors('payment')
        ->assertDispatched('toast');

    expect(Payment::withTrashed()->whereKey($payment->getKey())->exists())->toBeTrue()
        ->and(Payment::onlyTrashed()->whereKey($payment->getKey())->exists())->toBeTrue();

    $withHistory['attempt']->delete();
    $withHistory['refund']->delete();

    Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(PaymentIndex::class)
        ->call('forceDeletePayment', $payment->getKey())
        ->assertHasErrors('payment')
        ->assertDispatched('toast');

    expect(Payment::withTrashed()->whereKey($payment->getKey())->exists())->toBeTrue();

    Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(PaymentIndex::class)
        ->call('restorePayment', $payment->getKey())
        ->assertDispatched('toast');

    expect($payment->fresh()->trashed())->toBeFalse();

    $payment->delete();

    $attemptOnlyOrder = Order::factory()->create();
    $attemptOnly = OrderTestHelpers::attachPaymentAttempt($attemptOnlyOrder, PaymentStatus::Failed, PaymentAttemptStatus::Failed);
    $attemptOnly['payment']->delete();
    $attemptOnly['attempt']->delete();

    expect(fn () => app(ForceDeletePaymentService::class)->handle($attemptOnly['payment'], $admin))
        ->toThrow(ValidationException::class);

    $emptyOrder = Order::factory()->create();
    $emptyPayment = Payment::create([
        'order_id' => $emptyOrder->getKey(),
        'payment_number' => 'PAY-EMPTY-001',
        'amount' => $emptyOrder->total_amount,
        'currency' => $emptyOrder->currency,
        'status' => PaymentStatus::Pending,
    ]);
    $emptyPayment->delete();

    Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(PaymentIndex::class)
        ->call('forceDeletePayment', 'not-a-ulid')
        ->assertHasErrors('paymentId')
        ->call('forceDeletePayment', $emptyPayment->getKey())
        ->assertDispatched('toast');

    expect(Payment::withTrashed()->whereKey($emptyPayment->getKey())->exists())->toBeFalse();

    Livewire::actingAs(User::factory()->create(), 'admin')
        ->test(PaymentIndex::class)
        ->assertForbidden();
});

it('allows soft deletion of webhook events in terminal states and blocks active operations', function () {
    $admin = User::factory()->admin()->create();
    $gateway = PaymentGateway::create([
        'code' => 'delete-webhook-gateway',
        'name' => 'Delete Webhook Gateway',
        'is_active' => true,
        'supported_currencies' => ['USD'],
        'settings' => null,
    ]);
    $order = Order::factory()->create();
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Failed, PaymentAttemptStatus::Failed);

    $pending = WebhookEvent::create([
        'gateway_id' => $gateway->getKey(),
        'event_id' => 'evt_delete_pending',
        'event_type' => 'checkout.session.expired',
        'payload' => [],
        'status' => WebhookEventStatus::Pending,
    ]);
    $processing = WebhookEvent::create([
        'gateway_id' => $gateway->getKey(),
        'event_id' => 'evt_delete_processing',
        'event_type' => 'checkout.session.async_payment_succeeded',
        'payload' => [],
        'status' => WebhookEventStatus::Processing,
    ]);
    $processedLinked = WebhookEvent::create([
        'gateway_id' => $gateway->getKey(),
        'event_id' => 'evt_delete_processed_linked',
        'event_type' => 'checkout.session.completed',
        'payment_attempt_id' => $records['attempt']->getKey(),
        'payload' => [],
        'status' => WebhookEventStatus::Processed,
    ]);
    $failedUnlinked = WebhookEvent::create([
        'gateway_id' => $gateway->getKey(),
        'event_id' => 'evt_delete_failed',
        'event_type' => 'checkout.session.async_payment_failed',
        'payload' => [],
        'status' => WebhookEventStatus::Failed,
    ]);
    $ignoredUnlinked = WebhookEvent::create([
        'gateway_id' => $gateway->getKey(),
        'event_id' => 'evt_delete_ignored',
        'event_type' => 'checkout.session.expired',
        'payload' => [],
        'status' => WebhookEventStatus::Ignored,
    ]);

    Livewire::actingAs($admin, 'admin')
        ->test(WebhookIndex::class)
        ->assertSee('evt_delete_pending')
        ->assertSee('evt_delete_processing')
        ->assertSee('evt_delete_processed_linked')
        ->assertSee('evt_delete_failed')
        ->assertSee('evt_delete_ignored')
        ->assertDontSee('aria-label="حذف الحدث evt_delete_pending"', false)
        ->assertDontSee('aria-label="حذف الحدث evt_delete_processing"', false)
        ->assertSee('aria-label="حذف الحدث evt_delete_processed_linked"', false)
        ->assertSee('aria-label="حذف الحدث evt_delete_failed"', false)
        ->assertSee('aria-label="حذف الحدث evt_delete_ignored"', false)
        ->assertSee('await $wire.deleteEvent', false)
        ->assertSee('تأكيد حذف الحدث')
        ->call('deleteEvent', 'not-a-ulid')
        ->assertHasErrors('eventId')
        ->call('deleteEvent', $pending->getKey())
        ->assertHasErrors('webhook_event')
        ->assertDispatched('toast')
        ->call('deleteEvent', $processing->getKey())
        ->assertHasErrors('webhook_event')
        ->assertDispatched('toast');

    expect($pending->fresh()->trashed())->toBeFalse()
        ->and($processing->fresh()->trashed())->toBeFalse();

    foreach ([$processedLinked, $failedUnlinked, $ignoredUnlinked] as $event) {
        expect(app(DeleteWebhookEventService::class)->canDelete($event->fresh()))->toBeTrue();
    }

    expect(fn () => app(DeleteWebhookEventService::class)->handle($pending, $admin))
        ->toThrow(ValidationException::class);

    expect(fn () => app(DeleteWebhookEventService::class)->handle($processing, $admin))
        ->toThrow(ValidationException::class);

    app(DeleteWebhookEventService::class)->handle($processedLinked, $admin);

    expect($processedLinked->fresh()->trashed())->toBeTrue();

    $duplicate = app(ProcessStripeWebhookService::class)->handle($gateway, new WebhookResult(
        eventId: 'evt_delete_processed_linked',
        eventType: 'checkout.session.completed',
        paymentReference: $records['attempt']->gateway_reference,
        paymentStatus: PaymentAttemptStatus::Succeeded,
        amountMinor: $order->total_amount,
        currency: $order->currency,
        metadata: [
            'order_id' => (string) $order->getKey(),
            'payment_id' => (string) $records['payment']->getKey(),
            'payment_attempt_id' => (string) $records['attempt']->getKey(),
        ],
    ));

    expect($duplicate->fresh()->trashed())->toBeTrue()
        ->and($duplicate->fresh()->status)->toBe(WebhookEventStatus::Processed);
});

it('lists, restores, and permanently deletes only eligible trashed webhook events in the deleted tab', function () {
    $admin = User::factory()->admin()->create();
    $gateway = PaymentGateway::create([
        'code' => 'trash-gateway',
        'name' => 'Trash Gateway',
        'is_active' => true,
        'supported_currencies' => ['USD'],
        'settings' => null,
    ]);
    $order = Order::factory()->create(['order_number' => 'ORD-WEBHOOK-TRASH']);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Failed, PaymentAttemptStatus::Failed);
    $records['attempt']->update(['gateway_reference' => 'ref-webhook-trash']);

    $linked = WebhookEvent::create([
        'gateway_id' => $gateway->getKey(),
        'event_id' => 'evt_linked_trash',
        'event_type' => 'payment.failed',
        'payment_attempt_id' => $records['attempt']->getKey(),
        'payload' => ['secret' => 'never-webhook-trash-payload'],
        'status' => WebhookEventStatus::Processed,
    ]);
    $linked->delete();
    $linked->forceFill(['deleted_at' => Carbon::parse('2026-02-10 12:00:00')])->save();

    $unlinked = WebhookEvent::create([
        'gateway_id' => $gateway->getKey(),
        'event_id' => 'evt_unlinked_trash',
        'event_type' => 'checkout.session.expired',
        'payload' => [],
        'status' => WebhookEventStatus::Failed,
    ]);
    $unlinked->delete();
    $unlinked->forceFill(['deleted_at' => Carbon::parse('2026-03-15 12:00:00')])->save();

    $active = WebhookEvent::create([
        'gateway_id' => $gateway->getKey(),
        'event_id' => 'evt_active',
        'event_type' => 'charge.active_unique',
        'payload' => [],
        'status' => WebhookEventStatus::Pending,
    ]);

    expect(Route::has('dashboard.gateways.webhooks.trash'))->toBeFalse();

    Livewire::actingAs($admin, 'admin')
        ->test(WebhookIndex::class)
        ->assertSee('charge.active_unique')
        ->assertDontSee('evt_linked_trash')
        ->assertDontSee('evt_unlinked_trash');

    Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(WebhookIndex::class)
        ->assertSet('tab', 'deleted')
        ->assertSee('evt_linked_trash')
        ->assertSee('evt_unlinked_trash')
        ->assertSee('تاريخ الحذف')
        ->assertDontSee('charge.active_unique')
        ->assertDontSee('never-webhook-trash-payload');

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.gateways.webhooks', ['tab' => 'deleted']))
        ->assertOk()
        ->assertSee('evt_linked_trash')
        ->assertSee('evt_unlinked_trash')
        ->assertDontSee('charge.active_unique')
        ->assertDontSee('never-webhook-trash-payload');

    Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(WebhookIndex::class)
        ->set('search', 'ref-webhook-trash')
        ->assertSee('evt_linked_trash')
        ->assertDontSee('evt_unlinked_trash')
        ->set('search', '')
        ->call('applyFilters', 'failed', '', '')
        ->assertSee('evt_unlinked_trash')
        ->assertDontSee('evt_linked_trash')
        ->call('applyFilters', '', '', 'checkout.session.expired')
        ->assertSee('evt_unlinked_trash')
        ->assertDontSee('evt_linked_trash');

    Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(WebhookIndex::class)
        ->assertSee('aria-disabled="true"', false)
        ->call('forceDeleteEvent', $linked->getKey())
        ->assertHasErrors('webhook_event')
        ->assertDispatched('toast');

    expect(WebhookEvent::withTrashed()->whereKey($linked->getKey())->exists())->toBeTrue();

    expect(fn () => app(ForceDeleteWebhookEventService::class)->handle($linked, $admin))
        ->toThrow(ValidationException::class);

    Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(WebhookIndex::class)
        ->call('restoreEvent', $linked->getKey())
        ->assertDispatched('toast');

    expect($linked->fresh()->trashed())->toBeFalse();

    $linked->delete();

    Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(WebhookIndex::class)
        ->call('forceDeleteEvent', $unlinked->getKey())
        ->assertDispatched('toast');

    expect(WebhookEvent::withTrashed()->whereKey($unlinked->getKey())->exists())->toBeFalse()
        ->and($active->fresh()->trashed())->toBeFalse();

    Livewire::actingAs(User::factory()->create(), 'admin')
        ->test(WebhookIndex::class)
        ->assertForbidden();

    $this->actingAs(User::factory()->create(), 'admin')
        ->get(route('dashboard.gateways.webhooks', ['tab' => 'deleted']))
        ->assertForbidden();
});
