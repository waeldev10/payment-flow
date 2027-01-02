<?php

use App\Data\Payments\CheckoutSessionResult;
use App\Data\Payments\WebhookResult;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Livewire\Orders\PaymentStatusRefresh;
use App\Mail\OrderPaidMail;
use App\Models\Order;
use App\Models\User;
use App\Services\Payments\ProcessStripeWebhookService;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Support\FakePaymentGateway;
use Tests\Support\OrderTestHelpers;

it('queues one Arabic payment confirmation email to the order snapshot email when a verified webhook marks the order paid', function () {
    Mail::fake();
    Notification::fake();

    $customer = User::factory()->create([
        'name' => 'سالم العميل',
        'email' => 'current@example.test',
    ]);
    $order = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-PAID-EMAIL-001',
        'customer_email' => 'snapshot@example.test',
        'total_amount' => 12345,
        'currency' => 'SAR',
    ]);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['gateway']->update(['code' => 'stripe']);
    $records['attempt']->update(['gateway_reference' => 'cs_paid_email_001']);

    $result = new WebhookResult(
        eventId: 'evt_paid_email_001',
        eventType: 'checkout.session.completed',
        paymentReference: 'cs_paid_email_001',
        paymentStatus: PaymentAttemptStatus::Succeeded,
        amountMinor: 12345,
        currency: 'SAR',
        metadata: [
            'order_id' => (string) $order->getKey(),
            'payment_id' => (string) $records['payment']->getKey(),
            'payment_attempt_id' => (string) $records['attempt']->getKey(),
        ],
    );

    $processor = app(ProcessStripeWebhookService::class);
    $processor->handle($records['gateway'], $result);
    $processor->handle($records['gateway'], $result);

    Mail::assertQueuedOnce(OrderPaidMail::class);
    Mail::assertNothingSent();
    Mail::assertQueued(OrderPaidMail::class, function (OrderPaidMail $mail) use ($records): bool {
        $html = $mail->render();

        return $mail->hasTo('snapshot@example.test')
            && ! $mail->hasTo('current@example.test')
            && $mail->hasSubject(__('orders.paid_email.subject', ['order' => 'ORD-PAID-EMAIL-001']))
            && str_contains($html, 'سالم العميل')
            && str_contains($html, 'ORD-PAID-EMAIL-001')
            && str_contains($html, '123.45 SAR')
            && str_contains($html, (string) $records['payment']->payment_number)
            && str_contains($html, __('orders.paid_email.next_step'))
            && str_contains($html, 'dir="rtl"');
    });

    expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded);
});

it('queues the email when status refresh verifies a paid order and does not duplicate it on webhook replay', function () {
    Mail::fake();
    Notification::fake();

    $customer = User::factory()->create(['email' => 'refresh@example.test']);
    $order = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-PAID-EMAIL-REFRESH',
        'customer_email' => 'refresh@example.test',
        'total_amount' => 7100,
        'currency' => 'USD',
    ]);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['gateway']->update(['code' => 'stripe', 'is_active' => true]);
    $records['attempt']->forceFill([
        'gateway_reference' => 'cs_refresh_paid_email',
        'checkout_url' => 'https://checkout.stripe.test/refresh-paid-email',
    ])->save();

    $metadata = [
        'order_id' => (string) $order->getKey(),
        'payment_id' => (string) $records['payment']->getKey(),
        'payment_attempt_id' => (string) $records['attempt']->getKey(),
    ];

    $gateway = new FakePaymentGateway;
    $gateway->retrieveCheckoutSessionHandler = fn (string $providerReference): CheckoutSessionResult => new CheckoutSessionResult(
        retrieved: true,
        status: PaymentAttemptStatus::Succeeded,
        sessionStatus: 'complete',
        checkoutUrl: 'https://checkout.stripe.test/refresh-paid-email',
        providerReference: $providerReference,
        amountMinor: 7100,
        currency: 'USD',
        metadata: $metadata,
    );
    app()->instance(FakePaymentGateway::class, $gateway);
    config([
        'payment.default_gateway' => 'stripe',
        'payment.gateway_adapters.stripe' => FakePaymentGateway::class,
    ]);

    Livewire::actingAs($customer, 'web')
        ->test(PaymentStatusRefresh::class, ['orderId' => $order->getKey()])
        ->call('refresh')
        ->assertRedirect(route('orders.show', $order));

    Mail::assertQueuedOnce(OrderPaidMail::class);

    app(ProcessStripeWebhookService::class)->handle($records['gateway'], new WebhookResult(
        eventId: 'evt_refresh_paid_email_replay',
        eventType: 'checkout.session.completed',
        paymentReference: 'cs_refresh_paid_email',
        paymentStatus: PaymentAttemptStatus::Succeeded,
        amountMinor: 7100,
        currency: 'USD',
        metadata: $metadata,
    ));

    Mail::assertQueuedOnce(OrderPaidMail::class);

    expect($order->fresh()->status)->toBe(OrderStatus::Paid);
});

it('queues a paid email without a payment reference when an authorized order update marks the order paid', function () {
    Mail::fake();

    $customer = User::factory()->create(['name' => 'عميل يدوي']);
    $order = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-PAID-MANUAL-001',
        'customer_email' => 'manual@example.test',
        'total_amount' => 5000,
        'currency' => 'SAR',
    ]);

    $order->update([
        'status' => OrderStatus::Paid,
        'paid_at' => now(),
    ]);

    Mail::assertQueuedOnce(OrderPaidMail::class);
    Mail::assertQueued(OrderPaidMail::class, function (OrderPaidMail $mail): bool {
        $html = $mail->render();

        return $mail->hasTo('manual@example.test')
            && str_contains($html, 'عميل يدوي')
            && str_contains($html, '50.00 SAR')
            && ! str_contains($html, __('orders.paid_email.payment_reference'));
    });
});

it('does not queue an email for non-paid transitions, unrelated updates, or already-paid orders', function () {
    Mail::fake();

    $customer = User::factory()->create();

    $pending = Order::factory()->for($customer)->create(['status' => OrderStatus::Pending]);
    $pending->update(['status' => OrderStatus::Cancelled]);
    $pending->update(['total_amount' => 1234]);

    $paid = Order::factory()->for($customer)->create([
        'status' => OrderStatus::Paid,
        'paid_at' => now(),
    ]);
    $paid->update(['total_amount' => 9999]);
    $paid->update(['status' => OrderStatus::Refunded]);

    $anotherPending = Order::factory()->for($customer)->create(['status' => OrderStatus::Pending]);
    $anotherPending->update(['total_amount' => 4321]);

    Mail::assertNothingOutgoing();
});

it('keeps the payment successful and skips the email when the order snapshot email is invalid', function () {
    Mail::fake();
    Notification::fake();

    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-PAID-INVALID-EMAIL',
        'customer_email' => 'not-an-email',
        'total_amount' => 5000,
        'currency' => 'USD',
    ]);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['gateway']->update(['code' => 'stripe']);
    $records['attempt']->update(['gateway_reference' => 'cs_invalid_email']);

    app(ProcessStripeWebhookService::class)->handle($records['gateway'], new WebhookResult(
        eventId: 'evt_invalid_email',
        eventType: 'checkout.session.completed',
        paymentReference: 'cs_invalid_email',
        paymentStatus: PaymentAttemptStatus::Succeeded,
        amountMinor: 5000,
        currency: 'USD',
        metadata: [
            'order_id' => (string) $order->getKey(),
            'payment_id' => (string) $records['payment']->getKey(),
            'payment_attempt_id' => (string) $records['attempt']->getKey(),
        ],
    ));

    Mail::assertNothingOutgoing();

    expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Succeeded);
});

it('retries queued paid emails with backoff and logs permanent delivery failures safely', function () {
    $customer = User::factory()->create(['name' => 'Retry Buyer']);
    $order = Order::factory()->for($customer)->create([
        'status' => OrderStatus::Pending,
        'order_number' => 'ORD-RETRY-001',
        'customer_email' => 'retry@example.test',
        'total_amount' => 5000,
        'currency' => 'USD',
    ]);
    Queue::fake();

    $order->update([
        'status' => OrderStatus::Paid,
        'paid_at' => now(),
    ]);

    Queue::assertPushedTimes(SendQueuedMailable::class, 1);
    Queue::assertPushed(SendQueuedMailable::class, function (SendQueuedMailable $job): bool {
        $mail = $job->mailable;

        return $mail instanceof OrderPaidMail
            && $mail->hasTo('retry@example.test')
            && $mail->tries === 3
            && $mail->backoff() === [5, 30, 60];
    });

    Log::spy();
    $mail = new OrderPaidMail(
        orderNumber: 'ORD-RETRY-001',
        customerName: 'Retry Buyer',
        formattedTotal: '50.00 USD',
        paymentNumber: 'PAY-RETRY-001',
    );
    $mail->failed(new RuntimeException('smtp private detail'));

    Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context): bool {
        return $message === 'Order paid email delivery failed permanently.'
            && $context === [
                'order_number' => 'ORD-RETRY-001',
                'payment_number' => 'PAY-RETRY-001',
                'exception_type' => RuntimeException::class,
            ];
    });
});

it('does not reverse a successful payment when queuing the email fails', function () {
    Notification::fake();

    Mail::swap(new class
    {
        public function to(string $address): self
        {
            return $this;
        }

        public function queue(OrderPaidMail $mail): void
        {
            throw new RuntimeException('mail queue unavailable');
        }
    });

    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-PAID-MAIL-FAILURE',
        'customer_email' => 'buyer@example.test',
        'total_amount' => 8200,
        'currency' => 'USD',
    ]);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['gateway']->update(['code' => 'stripe']);
    $records['attempt']->update(['gateway_reference' => 'cs_mail_failure']);

    app(ProcessStripeWebhookService::class)->handle($records['gateway'], new WebhookResult(
        eventId: 'evt_mail_failure',
        eventType: 'checkout.session.completed',
        paymentReference: 'cs_mail_failure',
        paymentStatus: PaymentAttemptStatus::Succeeded,
        amountMinor: 8200,
        currency: 'USD',
        metadata: [
            'order_id' => (string) $order->getKey(),
            'payment_id' => (string) $records['payment']->getKey(),
            'payment_attempt_id' => (string) $records['attempt']->getKey(),
        ],
    ));

    expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Succeeded);
});
