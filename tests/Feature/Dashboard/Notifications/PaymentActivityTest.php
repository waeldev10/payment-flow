<?php

use App\Data\Payments\WebhookResult;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\WebhookEventStatus;
use App\Mail\OrderPaidMail;
use App\Models\Order;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Notifications\NotificationDestination;
use App\Notifications\PaymentActivityNotification;
use App\Notifications\PaymentSucceededNotification;
use App\Services\Payments\ProcessStripeWebhookService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\OrderTestHelpers;

it('notifies active admins once when a verified payment succeeds and stores an in-app customer notification', function () {
    $admin = User::factory()->admin()->create();
    $deletedAdmin = User::factory()->admin()->create();
    $deletedAdmin->delete();
    $customer = User::factory()->create(['email' => 'current-customer@example.test']);
    $order = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-ADMIN-NOTIFY-SUCCESS',
        'customer_email' => 'snapshot-customer@example.test',
        'total_amount' => 8200,
        'currency' => 'USD',
    ]);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['attempt']->update(['gateway_reference' => 'cs_admin_notify_success']);

    Notification::fake();
    Mail::fake();

    $result = new WebhookResult(
        eventId: 'evt_admin_notify_success',
        eventType: 'checkout.session.completed',
        paymentReference: 'cs_admin_notify_success',
        paymentStatus: PaymentAttemptStatus::Succeeded,
        amountMinor: 8200,
        currency: 'USD',
        metadata: [
            'order_id' => (string) $order->getKey(),
            'payment_id' => (string) $records['payment']->getKey(),
            'payment_attempt_id' => (string) $records['attempt']->getKey(),
        ],
    );

    $processor = app(ProcessStripeWebhookService::class);
    $processor->handle($records['gateway'], $result);
    $processor->handle($records['gateway'], $result);

    Notification::assertSentToTimes($admin, PaymentActivityNotification::class, 1);
    Notification::assertNotSentTo($deletedAdmin, PaymentActivityNotification::class);
    Notification::assertNotSentTo($customer, PaymentActivityNotification::class);

    $adminNotification = Notification::sent($admin, PaymentActivityNotification::class)->first();
    $payload = $adminNotification->toArray($admin);

    expect($adminNotification->operation)->toBe('succeeded')
        ->and($adminNotification->paymentNumber)->toBe($records['payment']->payment_number)
        ->and($payload['route'])->toBe('dashboard.payments.show')
        ->and($payload['route_parameters'])->toBe(['payment' => (string) $records['payment']->getKey()])
        ->and($payload)->not->toHaveKeys(['secret', 'payload', 'card_number', 'cvv']);

    $customerNotification = Notification::sent($customer, PaymentSucceededNotification::class)->first();

    expect($customerNotification->via($customer))->toBe(['database'])
        ->and($customerNotification->orderNumber)->toBe('ORD-ADMIN-NOTIFY-SUCCESS')
        ->and($customerNotification->paymentNumber)->toBe($records['payment']->payment_number)
        ->and($customerNotification->toArray($customer))->not->toHaveKeys(['secret', 'payload', 'card_number', 'cvv']);

    Mail::assertQueuedOnce(OrderPaidMail::class);
    Mail::assertQueued(OrderPaidMail::class, 'snapshot-customer@example.test');
    Mail::assertNothingSent();
});

it('notifies admins for verified payment failures and expirations', function (string $eventType, PaymentAttemptStatus $attemptStatus, string $operation) {
    $admin = User::factory()->admin()->create();
    $order = Order::factory()->for(User::factory()->create())->create([
        'total_amount' => 5100,
        'currency' => 'USD',
    ]);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);

    Notification::fake();

    app(ProcessStripeWebhookService::class)->handle($records['gateway'], new WebhookResult(
        eventId: 'evt_admin_'.$operation,
        eventType: $eventType,
        paymentReference: $records['attempt']->gateway_reference,
        paymentStatus: $attemptStatus,
        amountMinor: 5100,
        currency: 'USD',
        metadata: ['payment_attempt_id' => (string) $records['attempt']->getKey()],
    ));

    Notification::assertSentToTimes($admin, PaymentActivityNotification::class, 1);

    $notification = Notification::sent($admin, PaymentActivityNotification::class)->first();

    expect($notification->operation)->toBe($operation)
        ->and($notification->toArray($admin)['route'])->toBe('dashboard.payments.show')
        ->and($notification->toArray($admin)['route_parameters'])->toBe(['payment' => (string) $records['payment']->getKey()]);
})->with([
    'failed' => ['checkout.session.async_payment_failed', PaymentAttemptStatus::Failed, 'failed'],
    'expired' => ['checkout.session.expired', PaymentAttemptStatus::Expired, 'expired'],
]);

it('persists failed webhook processing and notifies administrators only once', function () {
    $admin = User::factory()->admin()->create();
    $order = Order::factory()->for(User::factory()->create())->create([
        'total_amount' => 6400,
        'currency' => 'USD',
    ]);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);

    $result = new WebhookResult(
        eventId: 'evt_admin_webhook_failure',
        eventType: 'checkout.session.completed',
        paymentReference: 'cs_mismatch_for_admin',
        paymentStatus: PaymentAttemptStatus::Succeeded,
        amountMinor: 6401,
        currency: 'USD',
        metadata: ['payment_attempt_id' => (string) $records['attempt']->getKey()],
    );

    $processor = app(ProcessStripeWebhookService::class);
    $event = $processor->handle($records['gateway'], $result);
    $processor->handle($records['gateway'], $result);

    expect($event->fresh()->status)->toBe(WebhookEventStatus::Failed)
        ->and($event->fresh()->last_error)->toBe(__('payments.webhook_payment_mismatch'))
        ->and(WebhookEvent::query()->where('event_id', 'evt_admin_webhook_failure')->count())->toBe(1)
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Processing)
        ->and($order->fresh()->status)->toBe(OrderStatus::Pending);

    $stored = $admin->notifications()
        ->where('type', PaymentActivityNotification::class)
        ->first();

    expect($admin->notifications()->where('type', PaymentActivityNotification::class)->count())->toBe(1)
        ->and($stored)->not->toBeNull()
        ->and($stored->data['operation'])->toBe('webhook_failed')
        ->and($stored->data['route'])->toBe('dashboard.gateways.webhooks.show')
        ->and($stored->data['route_parameters'])->toBe(['event' => (string) $event->getKey()])
        ->and($stored->data)->not->toHaveKeys(['secret', 'payload', 'raw_payload'])
        ->and(NotificationDestination::resolve($stored->data, $admin, 'admin'))
        ->toBe(route('dashboard.gateways.webhooks.show', $event, false));
});
