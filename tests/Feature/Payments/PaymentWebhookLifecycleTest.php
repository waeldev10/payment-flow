<?php

use App\Contracts\Notifications\NotificationDelivery;
use App\Data\Payments\WebhookResult;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\WebhookEventStatus;
use App\Models\Order;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Notifications\PaymentExpiredNotification;
use App\Notifications\PaymentFailedNotification;
use App\Services\Payments\ProcessStripeWebhookService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Tests\Support\OrderTestHelpers;

it('records async payment failure once and queues one safe in-app failure notification', function () {
    NotificationFacade::fake();
    Mail::fake();
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['total_amount' => 5100, 'currency' => 'USD']);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);

    $result = new WebhookResult(
        eventId: 'evt_async_failed_once',
        eventType: 'checkout.session.async_payment_failed',
        paymentReference: $records['attempt']->gateway_reference,
        paymentStatus: PaymentAttemptStatus::Failed,
        amountMinor: 5100,
        currency: 'USD',
        metadata: ['payment_attempt_id' => (string) $records['attempt']->getKey()],
    );
    $processor = app(ProcessStripeWebhookService::class);

    $event = $processor->handle($records['gateway'], $result);
    $processor->handle($records['gateway'], $result);

    expect($event->fresh()->status)->toBe(WebhookEventStatus::Processed)
        ->and($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Failed)
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Failed)
        ->and($order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($order->fresh()->paid_at)->toBeNull();

    NotificationFacade::assertSentToTimes($customer, PaymentFailedNotification::class, 1);
    $notification = NotificationFacade::sent($customer, PaymentFailedNotification::class)->first();

    expect($notification)->toBeInstanceOf(PaymentFailedNotification::class)
        ->and($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->via($customer))->toBe(['database'])
        ->and($notification->toArray($customer)['payment_number'])->toBe($records['payment']->payment_number)
        ->and($notification->toArray($customer))->not->toHaveKeys(['secret', 'payload', 'card_number', 'cvv']);

    Mail::assertNothingOutgoing();
});

it('records checkout expiry once and queues one safe in-app expiry notification', function () {
    NotificationFacade::fake();
    Mail::fake();
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['total_amount' => 3300, 'currency' => 'USD']);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);

    $result = new WebhookResult(
        eventId: 'evt_expired_once',
        eventType: 'checkout.session.expired',
        paymentReference: $records['attempt']->gateway_reference,
        paymentStatus: PaymentAttemptStatus::Expired,
        amountMinor: 3300,
        currency: 'USD',
        metadata: ['payment_attempt_id' => (string) $records['attempt']->getKey()],
    );
    $processor = app(ProcessStripeWebhookService::class);

    $processor->handle($records['gateway'], $result);
    $processor->handle($records['gateway'], $result);

    expect($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Expired)
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Expired)
        ->and($order->fresh()->status)->toBe(OrderStatus::Pending);

    NotificationFacade::assertSentToTimes($customer, PaymentExpiredNotification::class, 1);
    $notification = NotificationFacade::sent($customer, PaymentExpiredNotification::class)->first();

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->via($customer))->toBe(['database']);

    Mail::assertNothingOutgoing();
});

it('keeps the verified failure when notification delivery throws', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['total_amount' => 4100, 'currency' => 'USD']);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);

    app()->instance(NotificationDelivery::class, new class implements NotificationDelivery
    {
        public function send(User $recipient, Notification $notification): void
        {
            throw new RuntimeException('mail transport unavailable');
        }
    });

    $event = app(ProcessStripeWebhookService::class)->handle($records['gateway'], new WebhookResult(
        eventId: 'evt_failed_notification_down',
        eventType: 'checkout.session.async_payment_failed',
        paymentReference: $records['attempt']->gateway_reference,
        paymentStatus: PaymentAttemptStatus::Failed,
        amountMinor: 4100,
        currency: 'USD',
    ));

    expect($event->fresh()->status)->toBe(WebhookEventStatus::Processed)
        ->and($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Failed)
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Failed);
});

it('keeps an unpaid completed event processing without marking it completed or paid', function () {
    NotificationFacade::fake();
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['total_amount' => 2200, 'currency' => 'USD']);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Pending, PaymentAttemptStatus::Pending);

    $event = app(ProcessStripeWebhookService::class)->handle($records['gateway'], new WebhookResult(
        eventId: 'evt_completed_unpaid',
        eventType: 'checkout.session.completed',
        paymentReference: $records['attempt']->gateway_reference,
        paymentStatus: PaymentAttemptStatus::Processing,
        amountMinor: 2200,
        currency: 'USD',
    ));

    expect($event->fresh()->status)->toBe(WebhookEventStatus::Processed)
        ->and($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Processing)
        ->and($records['attempt']->fresh()->completed_at)->toBeNull()
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Processing)
        ->and($order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($order->fresh()->paid_at)->toBeNull();

    NotificationFacade::assertNothingSent();
});

it('processes webhooks for an existing attempt even after its gateway is disabled', function () {
    NotificationFacade::fake();
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['total_amount' => 7700, 'currency' => 'USD']);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['gateway']->update(['is_active' => false]);

    $event = app(ProcessStripeWebhookService::class)->handle($records['gateway'], new WebhookResult(
        eventId: 'evt_disabled_gateway_webhook',
        eventType: 'checkout.session.completed',
        paymentReference: $records['attempt']->gateway_reference,
        paymentStatus: PaymentAttemptStatus::Succeeded,
        amountMinor: 7700,
        currency: 'USD',
    ));

    expect($event->fresh()->status)->toBe(WebhookEventStatus::Processed)
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded);
});

it('does not regress a succeeded payment after a late expiry webhook', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create([
        'status' => OrderStatus::Paid,
        'paid_at' => now(),
    ]);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Succeeded, PaymentAttemptStatus::Succeeded);

    $event = app(ProcessStripeWebhookService::class)->handle($records['gateway'], new WebhookResult(
        eventId: 'evt_late_expiry',
        eventType: 'checkout.session.expired',
        paymentReference: $records['attempt']->gateway_reference,
        paymentStatus: PaymentAttemptStatus::Expired,
        amountMinor: $records['payment']->amount,
        currency: $records['payment']->currency,
    ));

    expect($event->fresh()->status)->toBe(WebhookEventStatus::Processed)
        ->and($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Succeeded)
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid);
});

it('associates a PaymentIntent event with its attempt only when required metadata and financial values match', function () {
    NotificationFacade::fake();
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['total_amount' => 6400, 'currency' => 'USD']);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $attempt = $records['attempt'];
    $attempt->update(['gateway_reference' => 'cs_intent_lifecycle']);
    $metadata = [
        'order_id' => (string) $order->getKey(),
        'payment_id' => (string) $records['payment']->getKey(),
        'payment_attempt_id' => (string) $attempt->getKey(),
    ];
    $processor = app(ProcessStripeWebhookService::class);

    $matched = $processor->handle($records['gateway'], new WebhookResult(
        eventId: 'evt_intent_lifecycle_matched',
        eventType: 'payment_intent.succeeded',
        paymentStatus: null,
        amountMinor: 6400,
        currency: 'USD',
        paymentIntentReference: 'pi_intent_lifecycle',
        metadata: $metadata,
    ));

    expect($matched->fresh()->status)->toBe(WebhookEventStatus::Ignored)
        ->and($matched->fresh()->payment_attempt_id)->toBe($attempt->getKey());

    $invalidResults = [
        new WebhookResult(
            eventId: 'evt_intent_lifecycle_missing_payment',
            eventType: 'payment_intent.succeeded',
            amountMinor: 6400,
            currency: 'USD',
            metadata: [
                'order_id' => $metadata['order_id'],
                'payment_attempt_id' => $metadata['payment_attempt_id'],
            ],
        ),
        new WebhookResult(
            eventId: 'evt_intent_lifecycle_wrong_order',
            eventType: 'payment_intent.succeeded',
            amountMinor: 6400,
            currency: 'USD',
            metadata: [...$metadata, 'order_id' => '01J00000000000000000000000'],
        ),
        new WebhookResult(
            eventId: 'evt_intent_lifecycle_wrong_amount',
            eventType: 'payment_intent.succeeded',
            amountMinor: 6401,
            currency: 'USD',
            metadata: $metadata,
        ),
        new WebhookResult(
            eventId: 'evt_intent_lifecycle_wrong_currency',
            eventType: 'payment_intent.succeeded',
            amountMinor: 6400,
            currency: 'SAR',
            metadata: $metadata,
        ),
    ];

    foreach ($invalidResults as $result) {
        $event = $processor->handle($records['gateway'], $result);

        expect($event->fresh()->status)->toBe(WebhookEventStatus::Ignored)
            ->and($event->fresh()->payment_attempt_id)->toBeNull();
    }

    expect($attempt->fresh()->status)->toBe(PaymentAttemptStatus::Processing)
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Processing)
        ->and($order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($order->fresh()->paid_at)->toBeNull();

    NotificationFacade::assertNothingSent();
});

it('labels PaymentIntent events as informational and ignores a payment intent failure', function () {
    NotificationFacade::fake();
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['total_amount' => 4800, 'currency' => 'USD']);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['attempt']->update(['gateway_reference' => 'cs_intent_failure']);
    $metadata = [
        'order_id' => (string) $order->getKey(),
        'payment_id' => (string) $records['payment']->getKey(),
        'payment_attempt_id' => (string) $records['attempt']->getKey(),
    ];

    $event = app(ProcessStripeWebhookService::class)->handle($records['gateway'], new WebhookResult(
        eventId: 'evt_intent_failed_ignored',
        eventType: 'payment_intent.payment_failed',
        paymentStatus: null,
        amountMinor: 4800,
        currency: 'USD',
        paymentIntentReference: 'pi_intent_failed_ignored',
        metadata: $metadata,
    ));

    expect($event->fresh()->status)->toBe(WebhookEventStatus::Ignored)
        ->and($event->fresh()->payment_attempt_id)->toBe($records['attempt']->getKey())
        ->and($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Processing)
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Processing)
        ->and($order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and(WebhookEvent::eventTypeLabel('payment_intent.succeeded'))
        ->toBe('إشعار معلوماتي: نجحت نية الدفع (لا يغيّر حالة الطلب)')
        ->and(WebhookEvent::eventTypeLabel('payment_intent.payment_failed'))
        ->toBe('إشعار معلوماتي: فشلت نية الدفع (لا يغيّر حالة الطلب)');

    NotificationFacade::assertNothingSent();
});

it('keeps webhook deduplication stable when the existing event was soft deleted', function () {
    $order = Order::factory()->create();
    $records = OrderTestHelpers::attachPaymentAttempt($order);
    $event = WebhookEvent::create([
        'gateway_id' => $records['gateway']->getKey(),
        'event_id' => 'evt_deleted_duplicate',
        'event_type' => 'checkout.session.completed',
        'payment_attempt_id' => $records['attempt']->getKey(),
        'payload' => [],
        'status' => WebhookEventStatus::Processed,
        'processed_at' => now(),
    ]);
    $event->delete();

    $processed = app(ProcessStripeWebhookService::class)->handle($records['gateway'], new WebhookResult(
        eventId: 'evt_deleted_duplicate',
        eventType: 'checkout.session.completed',
    ));

    expect($processed->is($event))->toBeTrue()
        ->and($processed->trashed())->toBeTrue()
        ->and(WebhookEvent::withTrashed()->where('event_id', 'evt_deleted_duplicate')->count())->toBe(1)
        ->and($processed->fresh()->status)->toBe(WebhookEventStatus::Processed);
});
