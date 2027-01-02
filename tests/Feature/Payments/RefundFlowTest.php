<?php

use App\Data\Payments\CheckoutSessionResult;
use App\Data\Payments\RefundRequest;
use App\Data\Payments\RefundResult;
use App\Data\Payments\RefundRetrievalResult;
use App\Data\Payments\WebhookResult;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\WebhookEventStatus;
use App\Gateways\Stripe\StripeGateway;
use App\Livewire\Dashboard\Payments\Refunds as PaymentRefunds;
use App\Livewire\Dashboard\Refunds\Index as RefundIndex;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\Refund;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Notifications\PaymentSucceededNotification;
use App\Notifications\RefundStatusChangedNotification;
use App\Services\Dashboard\Refunds\DeleteRefundService;
use App\Services\Dashboard\Refunds\ForceDeleteRefundService;
use App\Services\Payments\ProcessStripeWebhookService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Stripe\ApiRequestor;
use Stripe\Exception\ApiConnectionException;
use Stripe\HttpClient\ClientInterface;
use Tests\Support\FakePaymentGateway;
use Tests\Support\OrderTestHelpers;

function createRefundFixture(array $orderOverrides = []): array
{
    $customer = User::factory()->create([
        'name' => 'Refund Customer',
        'email' => 'refund-customer-'.Str::lower((string) Str::ulid()).'@example.test',
    ]);
    $order = Order::factory()->for($customer)->create(array_merge([
        'status' => OrderStatus::Paid,
        'paid_at' => now(),
        'total_amount' => 10000,
        'currency' => 'USD',
        'order_number' => 'ORD-REFUND-'.Str::upper((string) Str::ulid()),
    ], $orderOverrides));
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Succeeded, PaymentAttemptStatus::Succeeded);
    $stripeGateway = PaymentGateway::query()->where('code', 'stripe')->first();

    if ($stripeGateway === null) {
        $records['gateway']->update(['code' => 'stripe', 'name' => 'Stripe', 'is_active' => false]);
        $stripeGateway = $records['gateway'];
    } else {
        $records['attempt']->forceFill(['gateway_id' => $stripeGateway->getKey()])->save();
        $records['gateway']->delete();
    }

    $records['gateway'] = $stripeGateway;
    $records['attempt']->forceFill([
        'gateway_reference' => 'cs_refund_'.Str::lower((string) Str::ulid()),
        'response_data' => ['payment_intent_reference' => 'pi_refund_'.Str::lower((string) Str::ulid())],
    ])->save();

    return [...$records, 'customer' => $customer, 'order' => $order];
}

function createStoredRefund(
    array $fixture,
    int $amountMinor,
    RefundStatus $status = RefundStatus::Pending,
    ?string $gatewayRefundId = null,
): Refund {
    return Refund::query()->create([
        'payment_id' => $fixture['payment']->getKey(),
        'payment_attempt_id' => $fixture['attempt']->getKey(),
        'gateway_refund_id' => $gatewayRefundId,
        'amount' => $amountMinor,
        'currency' => $fixture['payment']->currency,
        'status' => $status,
        'reason' => 'Test refund',
        'idempotency_key' => 'refund-idem-'.Str::lower((string) Str::ulid()),
        'processed_at' => in_array($status, [RefundStatus::Succeeded, RefundStatus::Failed, RefundStatus::Cancelled], true) ? now() : null,
    ]);
}

function refundMetadata(array $fixture, Refund $refund): array
{
    return [
        'order_id' => (string) $fixture['order']->getKey(),
        'payment_id' => (string) $fixture['payment']->getKey(),
        'payment_attempt_id' => (string) $fixture['attempt']->getKey(),
        'refund_id' => (string) $refund->getKey(),
    ];
}

function bindFakeRefundGateway(
    Closure $handler,
    ?Closure $retrieveHandler = null,
    ?Closure $retrieveSessionHandler = null,
): FakePaymentGateway {
    $gateway = new FakePaymentGateway('stripe');
    $gateway->createRefundHandler = $handler;
    $gateway->retrieveRefundHandler = $retrieveHandler;
    $gateway->retrieveCheckoutSessionHandler = $retrieveSessionHandler;
    app()->instance(FakePaymentGateway::class, $gateway);
    config(['payment.gateway_adapters.stripe' => FakePaymentGateway::class]);

    return $gateway;
}

/**
 * @return array{0: string, 1: array<string, string>}
 */
function signedStripeWebhookRequest(array $event, string $secret): array
{
    $payload = json_encode($event, JSON_THROW_ON_ERROR);
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

    return [$payload, [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
    ]];
}

it('creates a partial refund through the admin endpoint as processing without changing payment state', function () {
    Notification::fake();
    Mail::fake();

    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $captured = [];
    bindFakeRefundGateway(function (RefundRequest $request) use (&$captured): RefundResult {
        $captured[] = $request;

        return new RefundResult(accepted: true, providerReference: 're_test_partial_1');
    });

    $idempotencyKey = (string) Str::ulid();
    $paymentIntentReference = $fixture['attempt']->fresh()->response_data['payment_intent_reference'];

    $this->actingAs($admin, 'admin')
        ->post(route('dashboard.payments.refunds.store', $fixture['payment']), [
            'amount' => '25.50',
            'reason' => 'Customer request',
            'idempotency_key' => $idempotencyKey,
        ])
        ->assertRedirect(route('dashboard.payments.show', $fixture['payment']))
        ->assertSessionHas('toast', [
            'type' => 'success',
            'title' => __('payments.toasts.refund_requested_title'),
            'message' => __('payments.refund_requested'),
        ]);

    $refund = Refund::query()->sole();

    expect($refund->status)->toBe(RefundStatus::Processing)
        ->and($refund->amount)->toBe(2550)
        ->and($refund->currency)->toBe('USD')
        ->and($refund->gateway_refund_id)->toBe('re_test_partial_1')
        ->and($refund->payment_id)->toBe((string) $fixture['payment']->getKey())
        ->and($refund->payment_attempt_id)->toBe((string) $fixture['attempt']->getKey())
        ->and($refund->reason)->toBe('Customer request')
        ->and($refund->idempotency_key)->toBe($idempotencyKey)
        ->and($refund->processed_at)->toBeNull()
        ->and($captured)->toHaveCount(1)
        ->and($captured[0]->amountMinor)->toBe(2550)
        ->and($captured[0]->currency)->toBe('USD')
        ->and($captured[0]->providerReference)->toBe((string) $fixture['attempt']->gateway_reference)
        ->and($captured[0]->paymentIntentReference)->toBe($paymentIntentReference)
        ->and($captured[0]->metadata)->toBe(refundMetadata($fixture, $refund))
        ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($fixture['order']->fresh()->status)->toBe(OrderStatus::Paid);

    Notification::assertSentTo($fixture['customer'], RefundStatusChangedNotification::class, function (RefundStatusChangedNotification $notification) use ($refund): bool {
        return $notification->admin === false
            && $notification->status === RefundStatus::Processing->value
            && $notification->refundId === (string) $refund->getKey();
    });
    Notification::assertSentTo($admin, RefundStatusChangedNotification::class, function (RefundStatusChangedNotification $notification) use ($refund): bool {
        return $notification->admin === true
            && $notification->status === RefundStatus::Processing->value
            && $notification->refundId === (string) $refund->getKey();
    });

    $this->actingAs($admin, 'admin')
        ->post(route('dashboard.payments.refunds.store', $fixture['payment']), [
            'amount' => '25.50',
            'reason' => 'Customer request',
            'idempotency_key' => $idempotencyKey,
        ])
        ->assertRedirect(route('dashboard.payments.show', $fixture['payment']))
        ->assertSessionHas('toast');

    expect(Refund::query()->count())->toBe(1)
        ->and($captured)->toHaveCount(1);
});

it('rejects an idempotency key reused for a different refund request', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $calls = 0;
    bindFakeRefundGateway(function () use (&$calls): RefundResult {
        $calls++;

        return new RefundResult(accepted: true, providerReference: 're_test_idem');
    });

    $idempotencyKey = (string) Str::ulid();

    $this->actingAs($admin, 'admin')
        ->post(route('dashboard.payments.refunds.store', $fixture['payment']), [
            'amount' => '20.00',
            'idempotency_key' => $idempotencyKey,
        ])
        ->assertRedirect(route('dashboard.payments.show', $fixture['payment']));

    $this->actingAs($admin, 'admin')
        ->from(route('dashboard.payments.show', $fixture['payment']))
        ->post(route('dashboard.payments.refunds.store', $fixture['payment']), [
            'amount' => '30.00',
            'idempotency_key' => $idempotencyKey,
        ])
        ->assertRedirect(route('dashboard.payments.show', $fixture['payment']))
        ->assertSessionHasErrors('idempotency_key')
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'error'
            && $toast['title'] === __('payments.toasts.refund_failed_title')
            && $toast['message'] === __('payments.refund_idempotency_conflict'));

    expect(Refund::query()->count())->toBe(1)
        ->and($calls)->toBe(1);
});

it('marks a definite provider rejection failed and allows the same amount to be retried', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $calls = 0;
    bindFakeRefundGateway(function () use (&$calls): RefundResult {
        $calls++;

        if ($calls === 1) {
            return new RefundResult(
                accepted: false,
                errorCode: 'provider_rejected',
                errorMessage: __('payments.provider_rejected'),
            );
        }

        return new RefundResult(accepted: true, providerReference: 're_test_retry');
    });

    $this->actingAs($admin, 'admin')
        ->post(route('dashboard.payments.refunds.store', $fixture['payment']), [
            'amount' => '100.00',
            'idempotency_key' => (string) Str::ulid(),
        ])
        ->assertRedirect(route('dashboard.payments.show', $fixture['payment']))
        ->assertSessionHas('toast', [
            'type' => 'error',
            'title' => __('payments.toasts.refund_failed_title'),
            'message' => __('payments.refund_failed'),
        ]);

    $failed = Refund::query()->sole();

    expect($failed->status)->toBe(RefundStatus::Failed)
        ->and($failed->processed_at)->not->toBeNull()
        ->and($failed->gateway_refund_id)->toBeNull()
        ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($fixture['order']->fresh()->status)->toBe(OrderStatus::Paid);

    $this->actingAs($admin, 'admin')
        ->post(route('dashboard.payments.refunds.store', $fixture['payment']), [
            'amount' => '100.00',
            'idempotency_key' => (string) Str::ulid(),
        ])
        ->assertRedirect(route('dashboard.payments.show', $fixture['payment']))
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'success');

    expect(Refund::query()->count())->toBe(2)
        ->and(Refund::query()->where('status', RefundStatus::Processing)->sole()->gateway_refund_id)->toBe('re_test_retry')
        ->and($calls)->toBe(2);
});

it('keeps an uncertain provider result processing and reserves its amount against further refunds', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    bindFakeRefundGateway(fn (): RefundResult => new RefundResult(
        accepted: false,
        uncertain: true,
        errorCode: 'provider_timeout',
        errorMessage: __('payments.provider_outcome_uncertain'),
    ));

    $this->actingAs($admin, 'admin')
        ->post(route('dashboard.payments.refunds.store', $fixture['payment']), [
            'amount' => '100.00',
            'idempotency_key' => (string) Str::ulid(),
        ])
        ->assertRedirect(route('dashboard.payments.show', $fixture['payment']))
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'success');

    $refund = Refund::query()->sole();

    expect($refund->status)->toBe(RefundStatus::Processing)
        ->and($refund->processed_at)->toBeNull()
        ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($fixture['order']->fresh()->status)->toBe(OrderStatus::Paid);

    $this->actingAs($admin, 'admin')
        ->from(route('dashboard.payments.show', $fixture['payment']))
        ->post(route('dashboard.payments.refunds.store', $fixture['payment']), [
            'amount' => '1.00',
            'idempotency_key' => (string) Str::ulid(),
        ])
        ->assertRedirect(route('dashboard.payments.show', $fixture['payment']))
        ->assertSessionHasErrors('amount');

    expect(Refund::query()->count())->toBe(1);
});

it('rejects a refund when there is no successful payment attempt', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $fixture['attempt']->forceFill(['status' => PaymentAttemptStatus::Failed])->save();

    $this->actingAs($admin, 'admin')
        ->from(route('dashboard.payments.show', $fixture['payment']))
        ->post(route('dashboard.payments.refunds.store', $fixture['payment']), [
            'amount' => '10.00',
            'idempotency_key' => (string) Str::ulid(),
        ])
        ->assertRedirect(route('dashboard.payments.show', $fixture['payment']))
        ->assertSessionHasErrors('refund')
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'error'
            && $toast['message'] === __('payments.refund_no_succeeded_attempt'));

    expect(Refund::query()->count())->toBe(0);
});

it('applies a verified refund success to payment and order status once and persists the payment intent', function () {
    Notification::fake();
    Mail::fake();
    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $fixture['attempt']->forceFill(['response_data' => null])->save();
    $refund = createStoredRefund($fixture, 4000, RefundStatus::Processing);
    $processor = app(ProcessStripeWebhookService::class);
    $result = new WebhookResult(
        eventId: 'evt_refund_succeeded_1',
        eventType: 'refund.updated',
        refundReference: 're_webhook_1',
        refundStatus: RefundStatus::Succeeded,
        amountMinor: 4000,
        currency: 'USD',
        paymentIntentReference: 'pi_from_refund_webhook',
        metadata: refundMetadata($fixture, $refund),
    );

    $event = $processor->handle($fixture['gateway'], $result);
    $processor->handle($fixture['gateway'], $result);

    expect($event->fresh()->status)->toBe(WebhookEventStatus::Processed)
        ->and($event->fresh()->refund_id)->toBe((string) $refund->getKey())
        ->and($event->fresh()->payment_attempt_id)->toBe((string) $fixture['attempt']->getKey())
        ->and($refund->fresh()->status)->toBe(RefundStatus::Succeeded)
        ->and($refund->fresh()->gateway_refund_id)->toBe('re_webhook_1')
        ->and($refund->fresh()->processed_at)->not->toBeNull()
        ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::PartiallyRefunded)
        ->and($fixture['order']->fresh()->status)->toBe(OrderStatus::PartiallyRefunded)
        ->and($fixture['attempt']->fresh()->response_data['payment_intent_reference'])->toBe('pi_from_refund_webhook');

    Notification::assertSentToTimes($fixture['customer'], RefundStatusChangedNotification::class, 1);
    Notification::assertSentToTimes($admin, RefundStatusChangedNotification::class, 1);
    $notification = Notification::sent($fixture['customer'], RefundStatusChangedNotification::class)->first();

    expect($notification->status)->toBe(RefundStatus::Succeeded->value)
        ->and($notification->refundId)->toBe((string) $refund->getKey())
        ->and($notification->toArray($fixture['customer']))->not->toHaveKeys(['secret', 'payload', 'card_number', 'cvv']);

    $second = createStoredRefund($fixture, 6000, RefundStatus::Pending);
    $secondEvent = $processor->handle($fixture['gateway'], new WebhookResult(
        eventId: 'evt_refund_succeeded_2',
        eventType: 'refund.updated',
        refundReference: 're_webhook_2',
        refundStatus: RefundStatus::Succeeded,
        amountMinor: 6000,
        currency: 'USD',
        metadata: refundMetadata($fixture, $second),
    ));

    expect($secondEvent->fresh()->status)->toBe(WebhookEventStatus::Processed)
        ->and($second->fresh()->status)->toBe(RefundStatus::Succeeded)
        ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::Refunded)
        ->and($fixture['order']->fresh()->status)->toBe(OrderStatus::Refunded);

    Notification::assertSentToTimes($fixture['customer'], RefundStatusChangedNotification::class, 2);
});

it('ignores late or conflicting refund webhook statuses after a refund reaches a terminal state', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $failed = createStoredRefund($fixture, 10000, RefundStatus::Failed);
    $processor = app(ProcessStripeWebhookService::class);

    $event = $processor->handle($fixture['gateway'], new WebhookResult(
        eventId: 'evt_refund_after_failed',
        eventType: 'refund.updated',
        refundReference: 're_after_failed',
        refundStatus: RefundStatus::Succeeded,
        amountMinor: 10000,
        currency: 'USD',
        metadata: refundMetadata($fixture, $failed),
    ));

    expect($event->fresh()->status)->toBe(WebhookEventStatus::Processed)
        ->and($failed->fresh()->status)->toBe(RefundStatus::Failed)
        ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($fixture['order']->fresh()->status)->toBe(OrderStatus::Paid);

    Notification::assertNotSentTo($fixture['customer'], RefundStatusChangedNotification::class);

    $fixtureTwo = createRefundFixture();
    $succeeded = createStoredRefund($fixtureTwo, 4000, RefundStatus::Processing);
    $processor->handle($fixtureTwo['gateway'], new WebhookResult(
        eventId: 'evt_refund_then_failed_success',
        eventType: 'refund.updated',
        refundReference: 're_then_failed',
        refundStatus: RefundStatus::Succeeded,
        amountMinor: 4000,
        currency: 'USD',
        metadata: refundMetadata($fixtureTwo, $succeeded),
    ));
    $lateFailure = $processor->handle($fixtureTwo['gateway'], new WebhookResult(
        eventId: 'evt_refund_then_failed_failure',
        eventType: 'refund.failed',
        refundReference: 're_then_failed',
        refundStatus: RefundStatus::Failed,
        amountMinor: 4000,
        currency: 'USD',
        metadata: refundMetadata($fixtureTwo, $succeeded),
    ));

    expect($lateFailure->fresh()->status)->toBe(WebhookEventStatus::Processed)
        ->and($succeeded->fresh()->status)->toBe(RefundStatus::Succeeded)
        ->and($fixtureTwo['payment']->fresh()->status)->toBe(PaymentStatus::PartiallyRefunded)
        ->and($fixtureTwo['order']->fresh()->status)->toBe(OrderStatus::PartiallyRefunded);

    Notification::assertSentToTimes($fixtureTwo['customer'], RefundStatusChangedNotification::class, 1);
});

it('fails mismatched refund webhooks and keeps unmatched refund events pending', function () {
    Notification::fake();
    $fixture = createRefundFixture();
    $refund = createStoredRefund($fixture, 4000, RefundStatus::Processing);
    $processor = app(ProcessStripeWebhookService::class);

    $mismatch = $processor->handle($fixture['gateway'], new WebhookResult(
        eventId: 'evt_refund_amount_mismatch',
        eventType: 'refund.updated',
        refundReference: 're_mismatch',
        refundStatus: RefundStatus::Succeeded,
        amountMinor: 4001,
        currency: 'USD',
        metadata: refundMetadata($fixture, $refund),
    ));

    expect($mismatch->fresh()->status)->toBe(WebhookEventStatus::Failed)
        ->and($mismatch->fresh()->last_error)->toBe(__('payments.webhook_refund_mismatch'))
        ->and($refund->fresh()->status)->toBe(RefundStatus::Processing)
        ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($fixture['order']->fresh()->status)->toBe(OrderStatus::Paid);

    $unmatched = $processor->handle($fixture['gateway'], new WebhookResult(
        eventId: 'evt_refund_unmatched',
        eventType: 'refund.updated',
        refundReference: 're_unknown',
        refundStatus: RefundStatus::Succeeded,
        amountMinor: 4000,
        currency: 'USD',
        metadata: [
            'order_id' => (string) $fixture['order']->getKey(),
            'payment_id' => (string) $fixture['payment']->getKey(),
            'payment_attempt_id' => (string) $fixture['attempt']->getKey(),
            'refund_id' => '01J00000000000000000000000',
        ],
    ));

    expect($unmatched->fresh()->status)->toBe(WebhookEventStatus::Pending)
        ->and($unmatched->fresh()->last_error)->toBe(__('payments.webhook_refund_unmatched'));

    Notification::assertNotSentTo($fixture['customer'], RefundStatusChangedNotification::class);
});

it('lists and filters refunds for administrators with statistics', function () {
    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $visible = createStoredRefund($fixture, 2500, RefundStatus::Succeeded, 're_visible_001');
    $failed = createStoredRefund($fixture, 1500, RefundStatus::Failed, 're_hidden_002');

    $component = Livewire::withQueryParams(['status' => 'succeeded', 'q' => 're_visible_001'])
        ->actingAs($admin, 'admin')
        ->test(RefundIndex::class)
        ->assertSet('search', 're_visible_001')
        ->assertSet('status', 'succeeded')
        ->assertSee('re_visible_001')
        ->assertSee('25.00 USD')
        ->assertDontSee('re_hidden_002')
        ->assertDontSee('15.00 USD');

    expect($component->instance()->statistics())->toBe([
        'total' => 2,
        'processing' => 0,
        'succeeded' => 1,
        'failed' => 1,
    ])->and($component->instance()->refunds->total())->toBe(1);

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.refunds.index'))
        ->assertOk()
        ->assertSee('re_visible_001')
        ->assertSee('re_hidden_002');

    expect($visible->status)->toBe(RefundStatus::Succeeded)
        ->and($failed->status)->toBe(RefundStatus::Failed);
});

it('shows active and deleted refund tabs with search, filters, authorization, and no refund notification panel', function () {
    $admin = User::factory()->admin()->create();
    $activeFixture = createRefundFixture(['order_number' => 'ORD-REFUND-ACTIVE-001']);
    $activeFixture['payment']->update(['payment_number' => 'PAY-REFUND-ACTIVE-001']);
    $activeFixture['customer']->update(['name' => 'Active Refund Customer', 'email' => 'active-refund@example.test']);
    $active = createStoredRefund($activeFixture, 2500, RefundStatus::Succeeded, 're_active_tab_001');

    $failedFixture = createRefundFixture(['order_number' => 'ORD-REFUND-TRASH-002']);
    $failedFixture['payment']->update(['payment_number' => 'PAY-REFUND-TRASH-002']);
    $failedFixture['customer']->update(['name' => 'Trash Refund Customer', 'email' => 'trash-refund@example.test']);
    $failed = createStoredRefund($failedFixture, 1500, RefundStatus::Failed, 're_deleted_failed_001');
    $failed->forceFill(['created_at' => Carbon::parse('2026-02-05 10:00:00')])->save();
    $failed->delete();
    $failed->forceFill(['deleted_at' => Carbon::parse('2026-02-10 12:00:00')])->save();

    $secondGateway = PaymentGateway::query()->create([
        'code' => 'refund-second-gateway',
        'name' => 'Refund Second Gateway',
        'is_active' => true,
        'supported_currencies' => ['USD'],
        'settings' => null,
    ]);
    $cancelledFixture = createRefundFixture(['order_number' => 'ORD-REFUND-TRASH-003']);
    $cancelledFixture['payment']->update(['payment_number' => 'PAY-REFUND-TRASH-003']);
    $cancelledFixture['attempt']->forceFill(['gateway_id' => $secondGateway->getKey()])->save();
    $cancelled = createStoredRefund($cancelledFixture, 1200, RefundStatus::Cancelled, 're_deleted_cancel_001');
    $cancelled->forceFill(['created_at' => Carbon::parse('2026-03-10 10:00:00')])->save();
    $cancelled->delete();
    $cancelled->forceFill(['deleted_at' => Carbon::parse('2026-03-15 12:00:00')])->save();

    $admin->notifications()->create([
        'id' => (string) Str::ulid(),
        'type' => RefundStatusChangedNotification::class,
        'data' => [
            'title' => 'إشعار استرداد عام محفوظ',
            'message' => 'يبقى هذا الإشعار في مركز الإشعارات.',
            'route' => 'dashboard.refunds.index',
        ],
        'read_at' => null,
    ]);

    Livewire::actingAs($admin, 'admin')
        ->test(RefundIndex::class)
        ->assertSee('re_active_tab_001')
        ->assertSee('PAY-REFUND-ACTIVE-001')
        ->assertDontSee('re_deleted_failed_001')
        ->assertDontSee('re_deleted_cancel_001')
        ->assertDontSee('الإشعارات المرتبطة');

    Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(RefundIndex::class)
        ->assertSet('tab', 'deleted')
        ->assertSee('re_deleted_failed_001')
        ->assertSee('re_deleted_cancel_001')
        ->assertSee('تاريخ الحذف')
        ->assertDontSee('re_active_tab_001');

    Livewire::withQueryParams(['tab' => 'invalid'])
        ->actingAs($admin, 'admin')
        ->test(RefundIndex::class)
        ->assertSet('tab', 'active')
        ->assertSee('re_active_tab_001')
        ->assertDontSee('re_deleted_failed_001');

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.refunds.index', ['tab' => 'deleted']))
        ->assertOk()
        ->assertSee('re_deleted_failed_001')
        ->assertSee('re_deleted_cancel_001')
        ->assertDontSee('re_active_tab_001')
        ->assertDontSee('الإشعارات المرتبطة');

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.notifications.index'))
        ->assertOk()
        ->assertSee('إشعار استرداد عام محفوظ');

    Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(RefundIndex::class)
        ->set('search', 'trash-refund@example.test')
        ->assertSee('re_deleted_failed_001')
        ->assertDontSee('re_deleted_cancel_001')
        ->set('search', 'ORD-REFUND-TRASH-003')
        ->assertSee('re_deleted_cancel_001')
        ->assertDontSee('re_deleted_failed_001')
        ->set('search', '')
        ->call('applyFilters', 'failed', '', '', '')
        ->assertSee('re_deleted_failed_001')
        ->assertDontSee('re_deleted_cancel_001')
        ->call('applyFilters', '', $secondGateway->getKey(), '', '')
        ->assertSee('re_deleted_cancel_001')
        ->assertDontSee('re_deleted_failed_001')
        ->call('applyFilters', '', '', '2026-02-01', '2026-02-28')
        ->assertSee('re_deleted_failed_001')
        ->assertDontSee('re_deleted_cancel_001')
        ->call('applyFilters', '', '', '2026-03-01', '2026-02-01')
        ->assertHasErrors('dateTo')
        ->call('clearFilters')
        ->assertSee('re_deleted_failed_001')
        ->assertSee('re_deleted_cancel_001');

    Livewire::actingAs(User::factory()->create(), 'admin')
        ->test(RefundIndex::class)
        ->assertForbidden();

    $this->actingAs(User::factory()->create(), 'admin')
        ->get(route('dashboard.refunds.index', ['tab' => 'deleted']))
        ->assertForbidden();

    expect($active->fresh()->trashed())->toBeFalse()
        ->and($failed->fresh()->trashed())->toBeTrue()
        ->and($cancelled->fresh()->trashed())->toBeTrue();
});

it('blocks soft deletion of active refunds and soft deletes and restores terminal refunds', function () {
    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $pending = createStoredRefund($fixture, 1000, RefundStatus::Pending, 're_delete_pending');
    $processing = createStoredRefund($fixture, 1000, RefundStatus::Processing, 're_delete_processing');
    $failed = createStoredRefund($fixture, 1000, RefundStatus::Failed, 're_delete_failed');
    $cancelled = createStoredRefund($fixture, 1000, RefundStatus::Cancelled, 're_delete_cancelled');
    $succeeded = createStoredRefund($fixture, 1000, RefundStatus::Succeeded, 're_delete_succeeded');

    expect(app(DeleteRefundService::class)->canDelete($pending->fresh()))->toBeFalse()
        ->and(app(DeleteRefundService::class)->canDelete($processing->fresh()))->toBeFalse()
        ->and(app(DeleteRefundService::class)->canDelete($failed->fresh()))->toBeTrue()
        ->and(app(DeleteRefundService::class)->canDelete($cancelled->fresh()))->toBeTrue()
        ->and(app(DeleteRefundService::class)->canDelete($succeeded->fresh()))->toBeTrue();

    $component = Livewire::actingAs($admin, 'admin')
        ->test(RefundIndex::class)
        ->assertSee('re_delete_pending')
        ->assertSee('re_delete_processing')
        ->assertSee('re_delete_failed')
        ->assertSee('re_delete_cancelled')
        ->assertSee('re_delete_succeeded')
        ->assertDontSee('aria-label="حذف الاسترداد re_delete_pending"', false)
        ->assertDontSee('aria-label="حذف الاسترداد re_delete_processing"', false)
        ->assertSee('aria-label="حذف الاسترداد re_delete_failed"', false)
        ->assertSee('aria-label="حذف الاسترداد re_delete_cancelled"', false)
        ->assertSee('aria-label="حذف الاسترداد re_delete_succeeded"', false)
        ->assertSee('await $wire.deleteRefund', false)
        ->assertSee('تأكيد حذف الاسترداد')
        ->call('deleteRefund', 'not-a-ulid')
        ->assertHasErrors('refundId')
        ->call('deleteRefund', $pending->getKey())
        ->assertHasErrors('refund')
        ->assertDispatched('toast')
        ->call('deleteRefund', $processing->getKey())
        ->assertHasErrors('refund')
        ->assertDispatched('toast');

    expect($pending->fresh()->trashed())->toBeFalse()
        ->and($processing->fresh()->trashed())->toBeFalse();

    $component->call('deleteRefund', $failed->getKey())
        ->assertHasNoErrors()
        ->assertDispatched('toast')
        ->assertDontSee('re_delete_failed')
        ->call('deleteRefund', $succeeded->getKey())
        ->assertHasNoErrors()
        ->assertDispatched('toast')
        ->set('tab', 'deleted')
        ->assertSee('re_delete_failed')
        ->assertSee('re_delete_succeeded')
        ->call('restoreRefund', $failed->getKey())
        ->assertHasNoErrors()
        ->assertDispatched('toast')
        ->assertDontSee('re_delete_failed')
        ->set('tab', 'active')
        ->assertSee('re_delete_failed');

    expect($failed->fresh()->trashed())->toBeFalse()
        ->and($succeeded->fresh()->trashed())->toBeTrue()
        ->and($pending->fresh()->trashed())->toBeFalse()
        ->and($processing->fresh()->trashed())->toBeFalse();

    $customer = User::factory()->create();

    expect(fn () => app(DeleteRefundService::class)->handle($cancelled->fresh(), $customer))
        ->toThrow(AuthorizationException::class);
});

it('restores and permanently deletes only eligible trashed refunds and protects financial history', function () {
    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $succeeded = createStoredRefund($fixture, 2500, RefundStatus::Succeeded, 're_force_succeeded');
    $succeeded->delete();

    $historyFixture = createRefundFixture();
    $withHistory = createStoredRefund($historyFixture, 1500, RefundStatus::Failed, 're_force_history');
    WebhookEvent::create([
        'gateway_id' => $historyFixture['gateway']->getKey(),
        'event_id' => 'evt_refund_history_retained',
        'event_type' => 'refund.failed',
        'refund_id' => $withHistory->getKey(),
        'payload' => [],
        'status' => WebhookEventStatus::Processed,
    ])->delete();
    $withHistory->delete();

    $allowedFixture = createRefundFixture();
    $allowed = createStoredRefund($allowedFixture, 1200, RefundStatus::Cancelled, 're_force_allowed');
    $allowed->delete();

    $pendingFixture = createRefundFixture();
    $pending = createStoredRefund($pendingFixture, 1000, RefundStatus::Pending, 're_force_pending');
    $pending->delete();

    expect(app(ForceDeleteRefundService::class)->canForceDelete($withHistory->fresh()))->toBeFalse()
        ->and(app(ForceDeleteRefundService::class)->canForceDelete($allowed->fresh()))->toBeTrue();

    $component = Livewire::withQueryParams(['tab' => 'deleted'])
        ->actingAs($admin, 'admin')
        ->test(RefundIndex::class)
        ->assertSee('re_force_succeeded')
        ->assertSee('re_force_history')
        ->assertSee('re_force_allowed')
        ->assertSee('re_force_pending')
        ->assertSee('aria-disabled="true"', false)
        ->assertSee('aria-label="استعادة الاسترداد re_force_allowed"', false)
        ->assertSee('aria-label="حذف الاسترداد re_force_allowed نهائياً"', false)
        ->assertDontSee('aria-label="حذف الاسترداد re_force_succeeded نهائياً"', false)
        ->assertDontSee('aria-label="حذف الاسترداد re_force_history نهائياً"', false)
        ->assertDontSee('aria-label="حذف الاسترداد re_force_pending نهائياً"', false)
        ->assertSee('تأكيد الحذف النهائي للاسترداد')
        ->call('forceDeleteRefund', 'not-a-ulid')
        ->assertHasErrors('refundId')
        ->call('forceDeleteRefund', $succeeded->getKey())
        ->assertHasErrors('refund')
        ->assertDispatched('toast')
        ->call('forceDeleteRefund', $withHistory->getKey())
        ->assertHasErrors('refund')
        ->assertDispatched('toast')
        ->call('forceDeleteRefund', $pending->getKey())
        ->assertHasErrors('refund')
        ->assertDispatched('toast');

    expect(Refund::withTrashed()->whereKey($succeeded->getKey())->exists())->toBeTrue()
        ->and(Refund::withTrashed()->whereKey($withHistory->getKey())->exists())->toBeTrue()
        ->and(Refund::withTrashed()->whereKey($pending->getKey())->exists())->toBeTrue();

    $component->call('forceDeleteRefund', $allowed->getKey())
        ->assertHasNoErrors()
        ->assertDispatched('toast')
        ->assertDontSee('re_force_allowed')
        ->call('restoreRefund', $succeeded->getKey())
        ->assertHasNoErrors()
        ->assertDispatched('toast');

    expect(Refund::withTrashed()->whereKey($allowed->getKey())->exists())->toBeFalse()
        ->and($succeeded->fresh()->trashed())->toBeFalse()
        ->and($withHistory->fresh()->trashed())->toBeTrue();

    $customer = User::factory()->create();

    expect(fn () => app(ForceDeleteRefundService::class)->handle($withHistory->fresh(), $customer))
        ->toThrow(AuthorizationException::class);
});

it('protects refund listing and creation endpoints from unauthorized users', function () {
    $customer = User::factory()->create();
    $fixture = createRefundFixture();

    $this->actingAs($customer, 'web')
        ->get(route('dashboard.refunds.index'))
        ->assertRedirect(route('admin.login'));

    $this->actingAs($customer, 'web')
        ->post(route('dashboard.payments.refunds.store', $fixture['payment']), [
            'amount' => '10.00',
            'idempotency_key' => (string) Str::ulid(),
        ])
        ->assertRedirect(route('admin.login'));

    expect(Refund::query()->count())->toBe(0);
});

it('renders the refund form and confirmation dialog for eligible payments', function () {
    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $fixture['payment']->update(['payment_number' => 'PAY-REFUND-UI-001']);

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.payments.show', $fixture['payment']))
        ->assertOk()
        ->assertSee('id="refund-form"', false)
        ->assertSee('refund-confirm-title', false)
        ->assertSee('استرداد مبلغ')
        ->assertSee('تأكيد الاسترداد')
        ->assertSee('idempotency_key', false)
        ->assertSee('wire:model="amount"', false)
        ->assertDontSee('action="'.route('dashboard.payments.refunds.store', $fixture['payment']).'"', false)
        ->assertSee('100.00 USD')
        ->assertSee('PAY-REFUND-UI-001');
});

it('forbids refunding a failed payment and hides the refund form', function () {
    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $fixture['payment']->forceFill(['status' => PaymentStatus::Failed])->save();

    $this->actingAs($admin, 'admin')
        ->post(route('dashboard.payments.refunds.store', $fixture['payment']), [
            'amount' => '10.00',
            'idempotency_key' => (string) Str::ulid(),
        ])
        ->assertForbidden();

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.payments.show', $fixture['payment']))
        ->assertOk()
        ->assertDontSee('id="refund-form"', false)
        ->assertDontSee('refund-confirm-title', false)
        ->assertSee('لا يتوفر خيار الاسترداد لهذه الدفعة حالياً.');

    expect(Refund::query()->count())->toBe(0);
});

it('hides the refund form while the full amount is reserved by processing refunds', function () {
    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    createStoredRefund($fixture, 10000, RefundStatus::Processing, 're_full_processing');

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.payments.show', $fixture['payment']))
        ->assertOk()
        ->assertDontSee('id="refund-form"', false)
        ->assertSee('0.00 USD')
        ->assertSee('لا يتوفر مبلغ متبقٍ للاسترداد حالياً.');
});

it('escapes refund reasons and customer names in the refunds list', function () {
    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $fixture['customer']->update(['name' => '<b>Refund Customer</b>']);
    $refund = createStoredRefund($fixture, 2500, RefundStatus::Succeeded, 're_escape_001');
    $refund->forceFill(['reason' => '<script>alert(1)</script>'])->save();

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.refunds.index'))
        ->assertOk()
        ->assertSee('&lt;b&gt;Refund Customer&lt;/b&gt;', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<b>Refund Customer</b>', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

it('parses signed Stripe refund webhooks and maps provider statuses safely', function () {
    $secret = 'whsec_refund_placeholder';
    config(['services.stripe.webhook_secret' => $secret]);
    $gateway = app(StripeGateway::class);
    $signed = function (array $event) use ($secret): array {
        $payload = json_encode($event, JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        return [$payload, ['stripe-signature' => "t={$timestamp},v1={$signature}"]];
    };

    [$payload, $headers] = $signed([
        'id' => 'evt_refund_parse_succeeded',
        'object' => 'event',
        'type' => 'refund.updated',
        'data' => ['object' => [
            'id' => 're_parse_succeeded',
            'object' => 'refund',
            'status' => 'succeeded',
            'amount' => 2500,
            'currency' => 'usd',
            'payment_intent' => 'pi_parse_refund',
            'metadata' => [
                'order_id' => 'order-ulid',
                'payment_id' => 'payment-ulid',
                'payment_attempt_id' => 'attempt-ulid',
                'refund_id' => 'refund-ulid',
                'unsafe' => 'discard-this',
            ],
        ]],
    ]);

    $result = $gateway->parseVerifiedWebhook($payload, $headers);

    expect($result->eventId)->toBe('evt_refund_parse_succeeded')
        ->and($result->eventType)->toBe('refund.updated')
        ->and($result->refundReference)->toBe('re_parse_succeeded')
        ->and($result->refundStatus)->toBe(RefundStatus::Succeeded)
        ->and($result->amountMinor)->toBe(2500)
        ->and($result->currency)->toBe('USD')
        ->and($result->paymentIntentReference)->toBe('pi_parse_refund')
        ->and($result->metadata)->toHaveKeys(['order_id', 'payment_id', 'payment_attempt_id', 'refund_id'])
        ->and($result->metadata)->not->toHaveKey('unsafe');

    [$failedPayload, $failedHeaders] = $signed([
        'id' => 'evt_refund_parse_failed',
        'object' => 'event',
        'type' => 'refund.failed',
        'data' => ['object' => [
            'id' => 're_parse_failed',
            'object' => 'refund',
            'status' => 'pending',
            'amount' => 1200,
            'currency' => 'usd',
            'metadata' => ['refund_id' => 'refund-ulid'],
        ]],
    ]);

    expect($gateway->parseVerifiedWebhook($failedPayload, $failedHeaders)->refundStatus)->toBe(RefundStatus::Failed);
});

it('applies signed Stripe refund webhooks end to end and processes duplicate deliveries once', function () {
    Notification::fake();
    Mail::fake();

    $secret = 'whsec_refund_placeholder';
    config([
        'services.stripe.webhook_secret' => $secret,
        'services.stripe.mode' => 'sandbox',
    ]);
    $fixture = createRefundFixture();
    $refund = createStoredRefund($fixture, 4000, RefundStatus::Processing);
    $expectedIntent = $fixture['attempt']->fresh()->response_data['payment_intent_reference'];
    [$payload, $server] = signedStripeWebhookRequest([
        'id' => 'evt_refund_http_succeeded',
        'object' => 'event',
        'type' => 'refund.updated',
        'livemode' => false,
        'data' => ['object' => [
            'id' => 're_http_succeeded',
            'object' => 'refund',
            'status' => 'succeeded',
            'amount' => 4000,
            'currency' => 'usd',
            'payment_intent' => $expectedIntent,
            'metadata' => refundMetadata($fixture, $refund),
        ]],
    ], $secret);

    $this->call('POST', route('webhooks.stripe'), [], [], [], $server, $payload)
        ->assertOk()
        ->assertJson(['received' => true]);
    $this->call('POST', route('webhooks.stripe'), [], [], [], $server, $payload)
        ->assertOk()
        ->assertJson(['received' => true]);

    $event = WebhookEvent::query()->where('event_id', 'evt_refund_http_succeeded')->sole();

    expect($event->status)->toBe(WebhookEventStatus::Processed)
        ->and($event->refund_id)->toBe((string) $refund->getKey())
        ->and($event->payment_attempt_id)->toBe((string) $fixture['attempt']->getKey())
        ->and($refund->fresh()->status)->toBe(RefundStatus::Succeeded)
        ->and($refund->fresh()->gateway_refund_id)->toBe('re_http_succeeded')
        ->and($refund->fresh()->processed_at)->not->toBeNull()
        ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::PartiallyRefunded)
        ->and($fixture['order']->fresh()->status)->toBe(OrderStatus::PartiallyRefunded);

    Notification::assertSentToTimes($fixture['customer'], RefundStatusChangedNotification::class, 1);
});

it('routes signed Stripe refund failure and cancellation events without changing payment state', function () {
    Notification::fake();
    Mail::fake();

    $secret = 'whsec_refund_placeholder';
    config(['services.stripe.webhook_secret' => $secret]);
    $failedFixture = createRefundFixture();
    $failed = createStoredRefund($failedFixture, 4000, RefundStatus::Processing, 're_http_failed');
    [$failedPayload, $failedServer] = signedStripeWebhookRequest([
        'id' => 'evt_refund_http_failed',
        'object' => 'event',
        'type' => 'refund.failed',
        'livemode' => false,
        'data' => ['object' => [
            'id' => 're_http_failed',
            'object' => 'refund',
            'status' => 'pending',
            'amount' => 4000,
            'currency' => 'usd',
            'payment_intent' => $failedFixture['attempt']->fresh()->response_data['payment_intent_reference'],
            'metadata' => refundMetadata($failedFixture, $failed),
        ]],
    ], $secret);

    $this->call('POST', route('webhooks.stripe'), [], [], [], $failedServer, $failedPayload)
        ->assertOk()
        ->assertJson(['received' => true]);

    $cancelledFixture = createRefundFixture();
    $cancelled = createStoredRefund($cancelledFixture, 4000, RefundStatus::Processing, 're_http_cancelled');
    [$cancelledPayload, $cancelledServer] = signedStripeWebhookRequest([
        'id' => 'evt_refund_http_cancelled',
        'object' => 'event',
        'type' => 'charge.refund.updated',
        'livemode' => false,
        'data' => ['object' => [
            'id' => 're_http_cancelled',
            'object' => 'refund',
            'status' => 'canceled',
            'amount' => 4000,
            'currency' => 'usd',
            'payment_intent' => $cancelledFixture['attempt']->fresh()->response_data['payment_intent_reference'],
            'metadata' => refundMetadata($cancelledFixture, $cancelled),
        ]],
    ], $secret);

    $this->call('POST', route('webhooks.stripe'), [], [], [], $cancelledServer, $cancelledPayload)
        ->assertOk()
        ->assertJson(['received' => true]);

    expect($failed->fresh()->status)->toBe(RefundStatus::Failed)
        ->and($failed->fresh()->processed_at)->not->toBeNull()
        ->and($cancelled->fresh()->status)->toBe(RefundStatus::Cancelled)
        ->and($cancelled->fresh()->processed_at)->not->toBeNull()
        ->and($failedFixture['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($failedFixture['order']->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($cancelledFixture['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($cancelledFixture['order']->fresh()->status)->toBe(OrderStatus::Paid)
        ->and(WebhookEvent::query()->where('event_id', 'evt_refund_http_failed')->sole()->status)->toBe(WebhookEventStatus::Processed)
        ->and(WebhookEvent::query()->where('event_id', 'evt_refund_http_cancelled')->sole()->status)->toBe(WebhookEventStatus::Processed);
});

it('ignores signed Stripe refund webhooks with an unmapped provider status', function () {
    Log::spy();

    $secret = 'whsec_refund_placeholder';
    config(['services.stripe.webhook_secret' => $secret]);
    $fixture = createRefundFixture();
    $refund = createStoredRefund($fixture, 4000, RefundStatus::Processing, 're_http_unknown');
    [$payload, $server] = signedStripeWebhookRequest([
        'id' => 'evt_refund_http_unknown',
        'object' => 'event',
        'type' => 'refund.updated',
        'livemode' => false,
        'data' => ['object' => [
            'id' => 're_http_unknown',
            'object' => 'refund',
            'status' => 'unknown_provider_state',
            'amount' => 4000,
            'currency' => 'usd',
            'payment_intent' => $fixture['attempt']->fresh()->response_data['payment_intent_reference'],
            'metadata' => refundMetadata($fixture, $refund),
        ]],
    ], $secret);

    $this->call('POST', route('webhooks.stripe'), [], [], [], $server, $payload)
        ->assertOk()
        ->assertJson(['received' => true]);

    $event = WebhookEvent::query()->where('event_id', 'evt_refund_http_unknown')->sole();

    expect($event->status)->toBe(WebhookEventStatus::Ignored)
        ->and($event->last_error)->toBe(__('payments.refund_status_unverifiable'))
        ->and($refund->fresh()->status)->toBe(RefundStatus::Processing)
        ->and($refund->fresh()->processed_at)->toBeNull()
        ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($fixture['order']->fresh()->status)->toBe(OrderStatus::Paid);

    Log::shouldHaveReceived('warning')->atLeast()->once();
});

it('creates Stripe refunds through the official SDK after resolving the payment intent from the checkout session', function () {
    config([
        'services.stripe.mode' => 'sandbox',
        'services.stripe.secret' => 'sk_test_refund_placeholder',
    ]);

    $client = new class implements ClientInterface
    {
        public array $calls = [];

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
        {
            $this->calls[] = compact('method', 'absUrl', 'headers', 'params');

            if (str_contains($absUrl, '/v1/checkout/sessions/')) {
                return [json_encode([
                    'id' => 'cs_refund_session',
                    'object' => 'checkout.session',
                    'payment_intent' => 'pi_refund_session',
                ]), 200, []];
            }

            if (str_contains($absUrl, '/v1/refunds')) {
                return [json_encode([
                    'id' => 're_refund_sdk',
                    'object' => 'refund',
                    'status' => 'pending',
                    'amount' => 2500,
                    'currency' => 'usd',
                ]), 200, []];
            }

            throw new RuntimeException('Unexpected Stripe endpoint.');
        }
    };
    ApiRequestor::setHttpClient($client);

    try {
        $result = app(StripeGateway::class)->createRefund(new RefundRequest(
            providerReference: 'cs_refund_session',
            amountMinor: 2500,
            currency: 'USD',
            idempotencyKey: 'idem-refund-sdk-1',
            metadata: ['refund_id' => 'refund-ulid'],
        ));

        expect($result->accepted)->toBeTrue()
            ->and($result->uncertain)->toBeFalse()
            ->and($result->providerReference)->toBe('re_refund_sdk')
            ->and($client->calls)->toHaveCount(2)
            ->and(strtoupper($client->calls[0]['method']))->toBe('GET')
            ->and($client->calls[0]['absUrl'])->toContain('/v1/checkout/sessions/cs_refund_session')
            ->and(strtoupper($client->calls[1]['method']))->toBe('POST')
            ->and($client->calls[1]['absUrl'])->toContain('/v1/refunds')
            ->and($client->calls[1]['params']['payment_intent'])->toBe('pi_refund_session')
            ->and($client->calls[1]['params']['amount'])->toBe(2500)
            ->and($client->calls[1]['params']['metadata'])->toBe(['refund_id' => 'refund-ulid'])
            ->and(collect($client->calls[1]['headers'])->first(fn (string $header): bool => str_starts_with($header, 'Idempotency-Key:')))->toContain('idem-refund-sdk-1');
    } finally {
        ApiRequestor::setHttpClient(null);
    }
});

it('normalizes Stripe refund rejection and timeout safely', function () {
    config([
        'services.stripe.mode' => 'sandbox',
        'services.stripe.secret' => 'sk_test_refund_placeholder',
    ]);

    $client = new class implements ClientInterface
    {
        public string $mode = 'reject';

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
        {
            if ($this->mode === 'timeout') {
                throw new ApiConnectionException('private refund transport detail');
            }

            return [json_encode(['error' => [
                'type' => 'invalid_request_error',
                'message' => 'private refund provider detail',
            ]]), 400, []];
        }
    };
    ApiRequestor::setHttpClient($client);

    try {
        $gateway = app(StripeGateway::class);
        $request = new RefundRequest(
            providerReference: 'cs_refund_session',
            amountMinor: 2500,
            currency: 'USD',
            idempotencyKey: 'idem-refund-failure',
            metadata: ['refund_id' => 'refund-ulid'],
            paymentIntentReference: 'pi_direct_refund',
        );

        $rejected = $gateway->createRefund($request);

        expect($rejected->accepted)->toBeFalse()
            ->and($rejected->uncertain)->toBeFalse()
            ->and($rejected->errorCode)->toBe('provider_rejected')
            ->and($rejected->errorMessage)->not->toContain('private refund provider detail');

        $client->mode = 'timeout';
        $timedOut = $gateway->createRefund($request);

        expect($timedOut->accepted)->toBeFalse()
            ->and($timedOut->uncertain)->toBeTrue()
            ->and($timedOut->errorCode)->toBe('provider_timeout')
            ->and($timedOut->errorMessage)->not->toContain('private refund transport detail');
    } finally {
        ApiRequestor::setHttpClient(null);
    }
});

it('submits the refund form through Livewire with Arabic validation and idempotent retries', function () {
    Notification::fake();
    Mail::fake();

    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $fixture['payment']->update(['payment_number' => 'PAY-REFUND-LIVEWIRE']);
    $calls = 0;
    bindFakeRefundGateway(function (RefundRequest $request) use (&$calls): RefundResult {
        $calls++;

        return new RefundResult(accepted: true, providerReference: 're_livewire_1');
    });

    Livewire::actingAs($admin, 'admin')
        ->test(PaymentRefunds::class, ['payment' => $fixture['payment']])
        ->set('amount', '')
        ->call('submit')
        ->assertHasErrors('amount')
        ->assertSee('يرجى إدخال مبلغ الاسترداد.')
        ->set('amount', 'abc')
        ->call('submit')
        ->assertHasErrors('amount')
        ->assertSee('حقل مبلغ الاسترداد يجب أن يكون رقم.')
        ->set('amount', '25.50')
        ->set('reason', 'طلب العميل')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertDispatched('toast')
        ->assertSee('25.50 USD')
        ->assertSee('re_livewire_1')
        ->assertSet('amount', '')
        ->assertSet('reason', '');

    $refund = Refund::query()->sole();

    expect($refund->status)->toBe(RefundStatus::Processing)
        ->and($refund->amount)->toBe(2550)
        ->and($refund->reason)->toBe('طلب العميل')
        ->and($calls)->toBe(1);

    Livewire::actingAs($admin, 'admin')
        ->test(PaymentRefunds::class, ['payment' => $fixture['payment']])
        ->set('idempotencyKey', $refund->idempotency_key)
        ->set('amount', '25.50')
        ->set('reason', 'طلب العميل')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertDispatched('toast');

    expect(Refund::query()->count())->toBe(1)
        ->and($calls)->toBe(1);
});

it('forbids non-admin access to the payment refunds component', function () {
    $fixture = createRefundFixture();

    Livewire::actingAs(User::factory()->create(), 'admin')
        ->test(PaymentRefunds::class, ['payment' => $fixture['payment']])
        ->assertForbidden();
});

it('removes the notifications card from payment details while keeping notifications in the notifications center', function () {
    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $fixture['payment']->update(['payment_number' => 'PAY-NOTIFY-REFUND-001']);
    $customer = $fixture['customer'];

    $customer->notifications()->create([
        'id' => (string) Str::ulid(),
        'type' => PaymentSucceededNotification::class,
        'data' => [
            'title' => 'تأكيد الدفع المحفوظ',
            'message' => 'رسالة دفع.',
            'payment_number' => 'PAY-NOTIFY-REFUND-001',
        ],
        'read_at' => null,
    ]);
    $customer->notifications()->create([
        'id' => (string) Str::ulid(),
        'type' => RefundStatusChangedNotification::class,
        'data' => [
            'title' => 'إشعار استرداد محفوظ في المركز',
            'message' => 'رسالة استرداد.',
            'payment_number' => 'PAY-NOTIFY-REFUND-001',
        ],
        'read_at' => null,
    ]);

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.payments.show', $fixture['payment']))
        ->assertOk()
        ->assertDontSee('الإشعارات المرتبطة')
        ->assertDontSee('تُعرض الإشعارات المسجلة في قاعدة البيانات فقط')
        ->assertDontSee('تأكيد الدفع المحفوظ')
        ->assertDontSee('إشعار استرداد محفوظ في المركز');

    $this->actingAs($customer, 'web')
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertSee('تأكيد الدفع المحفوظ')
        ->assertSee('إشعار استرداد محفوظ في المركز');

    expect($customer->notifications()->count())->toBe(2);
});

it('verifies a processing refund with matching Stripe evidence and applies the terminal status once', function () {
    Notification::fake();
    Mail::fake();

    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $refund = createStoredRefund($fixture, 4000, RefundStatus::Processing, 're_verify_ok');
    $expectedIntent = $fixture['attempt']->fresh()->response_data['payment_intent_reference'];

    bindFakeRefundGateway(
        fn (): RefundResult => new RefundResult(accepted: true),
        fn (string $providerReference): RefundRetrievalResult => new RefundRetrievalResult(
            retrieved: true,
            status: RefundStatus::Succeeded,
            providerStatus: 'succeeded',
            providerReference: $providerReference,
            amountMinor: 4000,
            currency: 'USD',
            paymentIntentReference: $expectedIntent,
            metadata: refundMetadata($fixture, $refund),
        ),
    );

    Livewire::actingAs($admin, 'admin')
        ->test(PaymentRefunds::class, ['payment' => $fixture['payment']])
        ->assertSee('re_verify_ok')
        ->assertSee('التحقق من الحالة')
        ->assertSee('wire:click="verifyRefund(\''.$refund->getKey().'\')"', false)
        ->assertSee('wire:target="verifyRefund(\''.$refund->getKey().'\')"', false)
        ->assertDontSee('@js(', false)
        ->call('verifyRefund', $refund->getKey())
        ->assertHasNoErrors()
        ->assertDispatched('toast')
        ->assertSee('ناجح');

    expect($refund->fresh()->status)->toBe(RefundStatus::Succeeded)
        ->and($refund->fresh()->processed_at)->not->toBeNull()
        ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::PartiallyRefunded)
        ->and($fixture['order']->fresh()->status)->toBe(OrderStatus::PartiallyRefunded);

    Notification::assertSentTo($fixture['customer'], RefundStatusChangedNotification::class);
});

it('accumulates multiple verified successful refunds and remains idempotent on repeated verification', function () {
    Notification::fake();
    Mail::fake();

    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $partial = createStoredRefund($fixture, 4000, RefundStatus::Processing, 're_verify_partial');
    $remaining = createStoredRefund($fixture, 6000, RefundStatus::Processing, 're_verify_remaining');
    $expectedIntent = $fixture['attempt']->fresh()->response_data['payment_intent_reference'];

    bindFakeRefundGateway(
        fn (): RefundResult => new RefundResult(accepted: true),
        function (string $providerReference) use ($fixture, $partial, $remaining, $expectedIntent): RefundRetrievalResult {
            $refund = $providerReference === 're_verify_partial' ? $partial : $remaining;

            return new RefundRetrievalResult(
                retrieved: true,
                status: RefundStatus::Succeeded,
                providerStatus: 'succeeded',
                providerReference: $providerReference,
                amountMinor: (int) $refund->amount,
                currency: 'USD',
                paymentIntentReference: $expectedIntent,
                metadata: refundMetadata($fixture, $refund),
            );
        },
    );

    Livewire::actingAs($admin, 'admin')
        ->test(PaymentRefunds::class, ['payment' => $fixture['payment']])
        ->call('verifyRefund', $partial->getKey())
        ->assertDispatched('toast', message: __('payments.refund_verification_succeeded'));

    expect($fixture['payment']->fresh()->status)->toBe(PaymentStatus::PartiallyRefunded)
        ->and($fixture['order']->fresh()->status)->toBe(OrderStatus::PartiallyRefunded);

    Livewire::actingAs($admin, 'admin')
        ->test(PaymentRefunds::class, ['payment' => $fixture['payment']])
        ->call('verifyRefund', $partial->getKey())
        ->assertDispatched('toast', message: __('payments.refund_already_resolved'));

    expect($fixture['payment']->fresh()->status)->toBe(PaymentStatus::PartiallyRefunded)
        ->and($fixture['order']->fresh()->status)->toBe(OrderStatus::PartiallyRefunded);

    Livewire::actingAs($admin, 'admin')
        ->test(PaymentRefunds::class, ['payment' => $fixture['payment']])
        ->call('verifyRefund', $remaining->getKey())
        ->assertDispatched('toast', message: __('payments.refund_verification_succeeded'));

    expect($partial->fresh()->status)->toBe(RefundStatus::Succeeded)
        ->and($remaining->fresh()->status)->toBe(RefundStatus::Succeeded)
        ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::Refunded)
        ->and($fixture['order']->fresh()->status)->toBe(OrderStatus::Refunded);

    Notification::assertSentToTimes($fixture['customer'], RefundStatusChangedNotification::class, 2);
});

it('keeps a processing refund unchanged while the provider still reports it pending', function () {
    Notification::fake();
    Mail::fake();

    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $refund = createStoredRefund($fixture, 4000, RefundStatus::Processing, 're_verify_pending');
    $expectedIntent = $fixture['attempt']->fresh()->response_data['payment_intent_reference'];

    bindFakeRefundGateway(
        fn (): RefundResult => new RefundResult(accepted: true),
        fn (string $providerReference): RefundRetrievalResult => new RefundRetrievalResult(
            retrieved: true,
            status: RefundStatus::Processing,
            providerStatus: 'pending',
            providerReference: $providerReference,
            amountMinor: 4000,
            currency: 'USD',
            paymentIntentReference: $expectedIntent,
            metadata: refundMetadata($fixture, $refund),
        ),
    );

    Livewire::actingAs($admin, 'admin')
        ->test(PaymentRefunds::class, ['payment' => $fixture['payment']])
        ->call('verifyRefund', $refund->getKey())
        ->assertHasNoErrors()
        ->assertDispatched('toast', message: __('payments.refund_verification_processing'));

    expect($refund->fresh()->status)->toBe(RefundStatus::Processing)
        ->and($refund->fresh()->processed_at)->toBeNull()
        ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($fixture['order']->fresh()->status)->toBe(OrderStatus::Paid);

    Notification::assertNotSentTo($fixture['customer'], RefundStatusChangedNotification::class);
});

it('verifies failed and cancelled refunds without changing payment or order state', function () {
    Notification::fake();
    Mail::fake();

    $admin = User::factory()->admin()->create();
    $failedFixture = createRefundFixture();
    $failed = createStoredRefund($failedFixture, 4000, RefundStatus::Processing, 're_verify_failed');
    $cancelledFixture = createRefundFixture();
    $cancelled = createStoredRefund($cancelledFixture, 4000, RefundStatus::Processing, 're_verify_cancelled');

    bindFakeRefundGateway(
        fn (): RefundResult => new RefundResult(accepted: true),
        function (string $providerReference) use ($failedFixture, $failed, $cancelledFixture, $cancelled): RefundRetrievalResult {
            $isFailed = $providerReference === 're_verify_failed';
            $fixture = $isFailed ? $failedFixture : $cancelledFixture;
            $refund = $isFailed ? $failed : $cancelled;

            return new RefundRetrievalResult(
                retrieved: true,
                status: $isFailed ? RefundStatus::Failed : RefundStatus::Cancelled,
                providerStatus: $isFailed ? 'failed' : 'canceled',
                providerReference: $providerReference,
                amountMinor: 4000,
                currency: 'USD',
                paymentIntentReference: $fixture['attempt']->fresh()->response_data['payment_intent_reference'],
                metadata: refundMetadata($fixture, $refund),
            );
        },
    );

    Livewire::actingAs($admin, 'admin')
        ->test(PaymentRefunds::class, ['payment' => $failedFixture['payment']])
        ->call('verifyRefund', $failed->getKey())
        ->assertHasNoErrors()
        ->assertDispatched('toast', message: __('payments.refund_verification_failed'));

    Livewire::actingAs($admin, 'admin')
        ->test(PaymentRefunds::class, ['payment' => $cancelledFixture['payment']])
        ->call('verifyRefund', $cancelled->getKey())
        ->assertHasNoErrors()
        ->assertDispatched('toast', message: __('payments.refund_verification_cancelled'));

    expect($failed->fresh()->status)->toBe(RefundStatus::Failed)
        ->and($failed->fresh()->processed_at)->not->toBeNull()
        ->and($cancelled->fresh()->status)->toBe(RefundStatus::Cancelled)
        ->and($cancelled->fresh()->processed_at)->not->toBeNull()
        ->and($failedFixture['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($failedFixture['order']->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($cancelledFixture['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($cancelledFixture['order']->fresh()->status)->toBe(OrderStatus::Paid);
});

it('rejects refunds linked to an attempt from another payment or a non-successful attempt without calling the provider', function () {
    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $otherFixture = createRefundFixture();
    $refund = createStoredRefund($fixture, 4000, RefundStatus::Processing, 're_wrong_attempt');
    $refund->forceFill(['payment_attempt_id' => $otherFixture['attempt']->getKey()])->save();
    $refundCalls = 0;
    $sessionCalls = 0;

    bindFakeRefundGateway(
        fn (): RefundResult => new RefundResult(accepted: true),
        function () use (&$refundCalls): RefundRetrievalResult {
            $refundCalls++;

            return new RefundRetrievalResult(retrieved: false);
        },
        function () use (&$sessionCalls): CheckoutSessionResult {
            $sessionCalls++;

            return new CheckoutSessionResult(retrieved: false);
        },
    );

    Livewire::actingAs($admin, 'admin')
        ->test(PaymentRefunds::class, ['payment' => $fixture['payment']])
        ->call('verifyRefund', $refund->getKey())
        ->assertDispatched('toast', message: __('payments.refund_attempt_invalid'));

    expect($refund->fresh()->status)->toBe(RefundStatus::Processing)
        ->and($refund->fresh()->processed_at)->toBeNull()
        ->and($refundCalls)->toBe(0)
        ->and($sessionCalls)->toBe(0);

    $failedAttemptFixture = createRefundFixture();
    $failedAttemptFixture['attempt']->forceFill(['status' => PaymentAttemptStatus::Failed])->save();
    $failedAttemptRefund = createStoredRefund($failedAttemptFixture, 4000, RefundStatus::Processing, 're_failed_attempt');

    Livewire::actingAs($admin, 'admin')
        ->test(PaymentRefunds::class, ['payment' => $failedAttemptFixture['payment']])
        ->call('verifyRefund', $failedAttemptRefund->getKey())
        ->assertDispatched('toast', message: __('payments.refund_attempt_invalid'));

    expect($failedAttemptRefund->fresh()->status)->toBe(RefundStatus::Processing)
        ->and($failedAttemptRefund->fresh()->processed_at)->toBeNull()
        ->and($refundCalls)->toBe(0)
        ->and($sessionCalls)->toBe(0);
});

it('verifies a refund through the installed Stripe SDK from the payment component', function () {
    Notification::fake();
    Mail::fake();

    config([
        'services.stripe.mode' => 'sandbox',
        'services.stripe.secret' => 'sk_test_refund_placeholder',
        'payment.gateway_adapters.stripe' => StripeGateway::class,
    ]);
    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $refund = createStoredRefund($fixture, 4000, RefundStatus::Processing, 're_live_sdk_http');
    $metadata = refundMetadata($fixture, $refund);

    $client = new class($metadata) implements ClientInterface
    {
        public array $calls = [];

        /**
         * @param  array<string, string>  $metadata
         */
        public function __construct(private readonly array $metadata) {}

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
        {
            $this->calls[] = compact('method', 'absUrl');

            return [json_encode([
                'id' => 're_live_sdk_http',
                'object' => 'refund',
                'status' => 'succeeded',
                'amount' => 4000,
                'currency' => 'usd',
                'payment_intent' => 'pi_live_sdk_http',
                'metadata' => $this->metadata,
            ]), 200, []];
        }
    };
    $fixture['attempt']->forceFill([
        'response_data' => ['payment_intent_reference' => 'pi_live_sdk_http'],
    ])->save();
    ApiRequestor::setHttpClient($client);

    try {
        Livewire::actingAs($admin, 'admin')
            ->test(PaymentRefunds::class, ['payment' => $fixture['payment']])
            ->call('verifyRefund', $refund->getKey())
            ->assertHasNoErrors()
            ->assertDispatched('toast', message: __('payments.refund_verification_succeeded'));

        expect(strtoupper($client->calls[0]['method']))->toBe('GET')
            ->and($client->calls[0]['absUrl'])->toContain('/v1/refunds/re_live_sdk_http')
            ->and($refund->fresh()->status)->toBe(RefundStatus::Succeeded)
            ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::PartiallyRefunded)
            ->and($fixture['order']->fresh()->status)->toBe(OrderStatus::PartiallyRefunded);
    } finally {
        ApiRequestor::setHttpClient(null);
    }
});

it('keeps processing refunds unchanged and logs when provider verification evidence is invalid', function () {
    Log::spy();

    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $refund = createStoredRefund($fixture, 4000, RefundStatus::Processing, 're_verify_mismatch');
    $expectedIntent = $fixture['attempt']->fresh()->response_data['payment_intent_reference'];
    $base = [
        'retrieved' => true,
        'status' => RefundStatus::Succeeded,
        'providerStatus' => 'succeeded',
        'providerReference' => 're_verify_mismatch',
        'amountMinor' => 4000,
        'currency' => 'USD',
        'paymentIntentReference' => $expectedIntent,
        'metadata' => refundMetadata($fixture, $refund),
    ];
    $responses = [
        array_merge($base, ['providerReference' => 're_verify_other']),
        array_merge($base, ['paymentIntentReference' => 'pi_other']),
        array_merge($base, ['amountMinor' => 4001]),
        array_merge($base, ['currency' => 'SAR']),
        array_merge($base, ['metadata' => array_merge($base['metadata'], ['refund_id' => '01J00000000000000000000000'])]),
        array_merge($base, ['metadata' => array_merge($base['metadata'], ['payment_id' => '01J00000000000000000000000'])]),
        array_merge($base, ['status' => null, 'providerStatus' => 'unknown_state']),
        array_merge($base, [
            'retrieved' => false,
            'status' => null,
            'providerStatus' => null,
            'errorCode' => 'provider_timeout',
            'errorMessage' => __('payments.provider_status_unavailable'),
        ]),
    ];
    $index = 0;
    bindFakeRefundGateway(
        fn (): RefundResult => new RefundResult(accepted: true),
        function (string $providerReference) use (&$index, $responses): RefundRetrievalResult {
            $response = $responses[$index++];

            return new RefundRetrievalResult(...$response);
        },
    );

    foreach ($responses as $response) {
        Livewire::actingAs($admin, 'admin')
            ->test(PaymentRefunds::class, ['payment' => $fixture['payment']])
            ->call('verifyRefund', $refund->getKey())
            ->assertHasNoErrors()
            ->assertDispatched('toast');
    }

    expect($refund->fresh()->status)->toBe(RefundStatus::Processing)
        ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($fixture['order']->fresh()->status)->toBe(OrderStatus::Paid);

    Log::shouldHaveReceived('warning')->atLeast()->once();
});

it('resolves a missing stored payment intent from the original successful checkout session before verification', function () {
    Notification::fake();
    Mail::fake();

    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $fixture['attempt']->forceFill(['response_data' => null])->save();
    $refund = createStoredRefund($fixture, 4000, RefundStatus::Processing, 're_verify_session_intent');
    $sessionReference = (string) $fixture['attempt']->fresh()->gateway_reference;
    $sessionCalls = 0;

    bindFakeRefundGateway(
        fn (): RefundResult => new RefundResult(accepted: true),
        fn (string $providerReference): RefundRetrievalResult => new RefundRetrievalResult(
            retrieved: true,
            status: RefundStatus::Succeeded,
            providerStatus: 'succeeded',
            providerReference: $providerReference,
            amountMinor: 4000,
            currency: 'USD',
            paymentIntentReference: 'pi_resolved_from_checkout_session',
            metadata: refundMetadata($fixture, $refund),
        ),
        function (string $providerReference) use (&$sessionCalls, $fixture, $sessionReference): CheckoutSessionResult {
            $sessionCalls++;

            return new CheckoutSessionResult(
                retrieved: true,
                status: PaymentAttemptStatus::Succeeded,
                sessionStatus: 'complete',
                providerReference: $sessionReference,
                amountMinor: $fixture['payment']->amount,
                currency: $fixture['payment']->currency,
                metadata: [
                    'order_id' => (string) $fixture['order']->getKey(),
                    'payment_id' => (string) $fixture['payment']->getKey(),
                    'payment_attempt_id' => (string) $fixture['attempt']->getKey(),
                ],
                paymentIntentReference: 'pi_resolved_from_checkout_session',
            );
        },
    );

    Livewire::actingAs($admin, 'admin')
        ->test(PaymentRefunds::class, ['payment' => $fixture['payment']])
        ->call('verifyRefund', $refund->getKey())
        ->assertHasNoErrors()
        ->assertDispatched('toast', message: __('payments.refund_verification_succeeded'));

    expect($sessionCalls)->toBe(1)
        ->and($refund->fresh()->status)->toBe(RefundStatus::Succeeded)
        ->and($fixture['attempt']->fresh()->response_data['payment_intent_reference'])->toBe('pi_resolved_from_checkout_session')
        ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::PartiallyRefunded)
        ->and($fixture['order']->fresh()->status)->toBe(OrderStatus::PartiallyRefunded);
});

it('reports a clear missing payment intent error when the original checkout session has no payment intent', function () {
    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $fixture['attempt']->forceFill(['response_data' => null])->save();
    $refund = createStoredRefund($fixture, 4000, RefundStatus::Processing, 're_missing_intent');
    $refundCalls = 0;
    $sessionCalls = 0;

    bindFakeRefundGateway(
        fn (): RefundResult => new RefundResult(accepted: true),
        function () use (&$refundCalls): RefundRetrievalResult {
            $refundCalls++;

            return new RefundRetrievalResult(retrieved: false);
        },
        function () use (&$sessionCalls, $fixture): CheckoutSessionResult {
            $sessionCalls++;

            return new CheckoutSessionResult(
                retrieved: true,
                status: PaymentAttemptStatus::Succeeded,
                sessionStatus: 'complete',
                providerReference: (string) $fixture['attempt']->gateway_reference,
                amountMinor: $fixture['payment']->amount,
                currency: $fixture['payment']->currency,
                metadata: [
                    'order_id' => (string) $fixture['order']->getKey(),
                    'payment_id' => (string) $fixture['payment']->getKey(),
                    'payment_attempt_id' => (string) $fixture['attempt']->getKey(),
                ],
                paymentIntentReference: null,
            );
        },
    );

    Livewire::actingAs($admin, 'admin')
        ->test(PaymentRefunds::class, ['payment' => $fixture['payment']])
        ->call('verifyRefund', $refund->getKey())
        ->assertHasNoErrors()
        ->assertDispatched('toast', message: __('payments.refund_payment_intent_missing'));

    expect($sessionCalls)->toBe(1)
        ->and($refundCalls)->toBe(0)
        ->and($refund->fresh()->status)->toBe(RefundStatus::Processing)
        ->and($refund->fresh()->processed_at)->toBeNull()
        ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($fixture['order']->fresh()->status)->toBe(OrderStatus::Paid);
});

it('does not call the provider for refunds without a reference or when the original attempt has no provider reference', function () {
    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $refund = createStoredRefund($fixture, 4000, RefundStatus::Processing, null);
    $refundCalls = 0;
    $sessionCalls = 0;
    bindFakeRefundGateway(
        fn (): RefundResult => new RefundResult(accepted: true),
        function () use (&$refundCalls): RefundRetrievalResult {
            $refundCalls++;

            return new RefundRetrievalResult(retrieved: false);
        },
        function () use (&$sessionCalls): CheckoutSessionResult {
            $sessionCalls++;

            return new CheckoutSessionResult(retrieved: false);
        },
    );

    Livewire::actingAs($admin, 'admin')
        ->test(PaymentRefunds::class, ['payment' => $fixture['payment']])
        ->assertDontSee('التحقق من الحالة')
        ->assertSee(__('payments.refund_verification_no_reference'))
        ->call('verifyRefund', $refund->getKey())
        ->assertDispatched('toast', message: __('payments.refund_verification_no_reference'));

    $fixture['attempt']->forceFill([
        'gateway_reference' => null,
        'response_data' => null,
    ])->save();
    $refundWithReference = createStoredRefund($fixture, 4000, RefundStatus::Processing, 're_no_intent');

    Livewire::actingAs($admin, 'admin')
        ->test(PaymentRefunds::class, ['payment' => $fixture['payment']])
        ->call('verifyRefund', $refundWithReference->getKey())
        ->assertDispatched('toast', message: __('payments.refund_payment_intent_missing'));

    expect($refund->fresh()->status)->toBe(RefundStatus::Processing)
        ->and($refundWithReference->fresh()->status)->toBe(RefundStatus::Processing)
        ->and($refundCalls)->toBe(0)
        ->and($sessionCalls)->toBe(0);
});

it('does not overwrite a terminal refund state confirmed while verification was in flight', function () {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $fixture = createRefundFixture();
    $refund = createStoredRefund($fixture, 4000, RefundStatus::Processing, 're_verify_stale');
    $expectedIntent = $fixture['attempt']->fresh()->response_data['payment_intent_reference'];

    bindFakeRefundGateway(
        fn (): RefundResult => new RefundResult(accepted: true),
        function (string $providerReference) use ($fixture, $refund, $expectedIntent): RefundRetrievalResult {
            $refund->forceFill(['status' => RefundStatus::Failed, 'processed_at' => now()])->save();

            return new RefundRetrievalResult(
                retrieved: true,
                status: RefundStatus::Succeeded,
                providerStatus: 'succeeded',
                providerReference: $providerReference,
                amountMinor: 4000,
                currency: 'USD',
                paymentIntentReference: $expectedIntent,
                metadata: refundMetadata($fixture, $refund),
            );
        },
    );

    Livewire::actingAs($admin, 'admin')
        ->test(PaymentRefunds::class, ['payment' => $fixture['payment']])
        ->call('verifyRefund', $refund->getKey())
        ->assertDispatched('toast');

    expect($refund->fresh()->status)->toBe(RefundStatus::Failed)
        ->and($refund->fresh()->processed_at)->not->toBeNull()
        ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($fixture['order']->fresh()->status)->toBe(OrderStatus::Paid);
});

it('retrieves and maps Stripe refund statuses safely through the gateway', function () {
    config([
        'services.stripe.mode' => 'sandbox',
        'services.stripe.secret' => 'sk_test_refund_placeholder',
    ]);

    $client = new class implements ClientInterface
    {
        public string $status = 'succeeded';

        public array $calls = [];

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
        {
            $this->calls[] = compact('method', 'absUrl', 'headers', 'params');

            if ($this->status === 'error') {
                return [json_encode(['error' => [
                    'type' => 'invalid_request_error',
                    'message' => 'private refund retrieval detail',
                ]]), 404, []];
            }

            return [json_encode([
                'id' => 're_gateway_map',
                'object' => 'refund',
                'status' => $this->status,
                'amount' => 2500,
                'currency' => 'usd',
                'payment_intent' => 'pi_gateway_map',
                'metadata' => [
                    'refund_id' => 'refund-ulid',
                    'unsafe' => 'discard-this',
                ],
            ]), 200, []];
        }
    };
    ApiRequestor::setHttpClient($client);

    try {
        $gateway = app(StripeGateway::class);
        $mappings = [
            'pending' => RefundStatus::Processing,
            'requires_action' => RefundStatus::Processing,
            'succeeded' => RefundStatus::Succeeded,
            'failed' => RefundStatus::Failed,
            'canceled' => RefundStatus::Cancelled,
            'cancelled' => RefundStatus::Cancelled,
        ];

        foreach ($mappings as $providerStatus => $expected) {
            $client->status = $providerStatus;
            $result = $gateway->retrieveRefund('re_gateway_map');

            expect($result->retrieved)->toBeTrue()
                ->and($result->status)->toBe($expected)
                ->and($result->providerStatus)->toBe($providerStatus)
                ->and($result->providerReference)->toBe('re_gateway_map')
                ->and($result->amountMinor)->toBe(2500)
                ->and($result->currency)->toBe('USD')
                ->and($result->paymentIntentReference)->toBe('pi_gateway_map')
                ->and($result->metadata)->toBe(['refund_id' => 'refund-ulid']);
        }

        $client->status = 'unknown_status';
        $unmapped = $gateway->retrieveRefund('re_gateway_map');

        expect($unmapped->retrieved)->toBeTrue()
            ->and($unmapped->status)->toBeNull()
            ->and($unmapped->providerStatus)->toBe('unknown_status');

        $client->status = 'error';
        $failed = $gateway->retrieveRefund('re_gateway_map');

        expect($failed->retrieved)->toBeFalse()
            ->and($failed->errorCode)->toBe('provider_unavailable')
            ->and($failed->errorMessage)->not->toContain('private refund retrieval detail');

        expect(strtoupper($client->calls[0]['method']))->toBe('GET')
            ->and($client->calls[0]['absUrl'])->toContain('/v1/refunds/re_gateway_map');
    } finally {
        ApiRequestor::setHttpClient(null);
    }
});
