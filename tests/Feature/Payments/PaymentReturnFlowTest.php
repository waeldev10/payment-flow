<?php

use App\Contracts\Payments\PaymentGateway;
use App\Data\Payments\CheckoutSessionRequest;
use App\Data\Payments\CheckoutSessionResult;
use App\Data\Payments\GatewayCapabilities;
use App\Data\Payments\PaymentResult;
use App\Data\Payments\RefundRequest;
use App\Data\Payments\RefundResult;
use App\Data\Payments\RefundRetrievalResult;
use App\Data\Payments\WebhookResult;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Livewire\Orders\PaymentStatusRefresh;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\User;
use App\Notifications\PaymentSucceededNotification;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Support\FakePaymentGateway;
use Tests\Support\OrderTestHelpers;

it('does not treat a success return URL as verified payment and keeps the order pending', function () {
    Notification::fake();
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['order_number' => 'ORD-RETURN-SAFE']);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);

    $this->actingAs($customer, 'web')
        ->get(route('orders.payment.return', ['order' => $order, 'result' => 'returned']))
        ->assertRedirect(route('orders.show', $order))
        ->assertSessionHas('payment_outcome', 'processing')
        ->assertSessionHas('payment_pending', true)
        ->assertSessionHas('toast', [
            'type' => 'info',
            'title' => __('payments.toasts.processing_title'),
            'message' => __('payments.return_outcome.processing'),
        ]);

    expect($order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($order->fresh()->paid_at)->toBeNull()
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Processing)
        ->and($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Processing);

    Notification::assertNotSentTo($customer, PaymentSucceededNotification::class);
});

it('shows a verified success outcome after the payment webhook already succeeded', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create([
        'status' => OrderStatus::Paid,
        'paid_at' => now(),
    ]);
    OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Succeeded, PaymentAttemptStatus::Succeeded);

    $this->followingRedirects()
        ->actingAs($customer, 'web')
        ->get(route('orders.payment.return', ['order' => $order, 'result' => 'returned']))
        ->assertOk()
        ->assertSee(__('payments.return_outcome.succeeded'));
});

it('shows failed and expired outcomes from persisted state and allows a fresh retry attempt', function (PaymentStatus $paymentStatus, PaymentAttemptStatus $attemptStatus, string $outcome) {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create();
    OrderTestHelpers::createOrderItem($order);
    $records = OrderTestHelpers::attachPaymentAttempt($order, $paymentStatus, $attemptStatus);

    $this->actingAs($customer, 'web')
        ->get(route('orders.payment.return', ['order' => $order, 'result' => 'returned']))
        ->assertRedirect(route('orders.show', $order))
        ->assertSessionHas('payment_outcome', $outcome)
        ->assertSessionHas('toast', [
            'type' => $outcome === 'failed' ? 'error' : 'warning',
            'title' => __($outcome === 'failed' ? 'payments.toasts.failed_title' : 'payments.toasts.expired_title'),
            'message' => __('payments.return_outcome.'.$outcome),
        ]);

    $gateway = new class implements PaymentGateway
    {
        public ?CheckoutSessionRequest $request = null;

        public function gatewayCode(): string
        {
            return 'stripe';
        }

        public function capabilities(): GatewayCapabilities
        {
            return new GatewayCapabilities(true, ['cards'], ['USD']);
        }

        public function createCheckoutSession(CheckoutSessionRequest $request): PaymentResult
        {
            $this->request = $request;

            return new PaymentResult(true, providerReference: 'cs_retry', checkoutUrl: 'https://checkout.stripe.test/retry');
        }

        public function retrieveCheckoutSession(string $providerReference): CheckoutSessionResult
        {
            throw new RuntimeException('Not used in this test.');
        }

        public function createRefund(RefundRequest $request): RefundResult
        {
            throw new RuntimeException('Not used in this test.');
        }

        public function retrieveRefund(string $providerReference): RefundRetrievalResult
        {
            throw new RuntimeException('Not used in this test.');
        }

        public function verifyWebhookSignature(string $payload, array $headers): bool
        {
            return false;
        }

        public function parseVerifiedWebhook(string $payload, array $headers): WebhookResult
        {
            throw new RuntimeException('Not used in this test.');
        }
    };
    app()->instance(PaymentGateway::class, $gateway);

    $records['gateway']->update(['code' => 'stripe', 'is_active' => true]);

    $this->actingAs($customer, 'web')
        ->post(route('orders.payment', $order))
        ->assertRedirect('https://checkout.stripe.test/retry');

    expect($records['attempt']->fresh()->status)->toBe($attemptStatus)
        ->and(PaymentAttempt::query()->where('payment_id', $records['payment']->getKey())->count())->toBe(2)
        ->and(PaymentAttempt::query()->where('payment_id', $records['payment']->getKey())->orderByDesc('attempt_number')->first()->attempt_number)->toBe(2)
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Processing);
})->with([
    'failed' => [PaymentStatus::Failed, PaymentAttemptStatus::Failed, 'failed'],
    'expired' => [PaymentStatus::Expired, PaymentAttemptStatus::Expired, 'expired'],
]);

it('treats cancelled return as UX feedback and reuses the same active checkout attempt', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create();
    OrderTestHelpers::createOrderItem($order);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['gateway']->update(['code' => 'stripe', 'is_active' => true]);
    $records['attempt']->forceFill([
        'checkout_url' => 'https://checkout.stripe.test/existing',
    ])->save();

    $gateway = new FakePaymentGateway;
    $gateway->createCheckoutSessionHandler = function (CheckoutSessionRequest $request): PaymentResult {
        throw new RuntimeException('An active attempt must be resumed without creating another session.');
    };
    $gateway->retrieveCheckoutSessionHandler = fn (string $providerReference): CheckoutSessionResult => new CheckoutSessionResult(
        retrieved: true,
        status: PaymentAttemptStatus::Processing,
        sessionStatus: 'open',
        checkoutUrl: 'https://checkout.stripe.test/existing',
        providerReference: $providerReference,
        amountMinor: $records['payment']->amount,
        currency: $records['payment']->currency,
        metadata: [
            'order_id' => (string) $order->getKey(),
            'payment_id' => (string) $records['payment']->getKey(),
            'payment_attempt_id' => (string) $records['attempt']->getKey(),
        ],
    );
    app()->instance(PaymentGateway::class, $gateway);
    app()->instance(FakePaymentGateway::class, $gateway);
    config([
        'payment.default_gateway' => 'stripe',
        'payment.gateway_adapters.stripe' => FakePaymentGateway::class,
    ]);

    $this->actingAs($customer, 'web')
        ->get(route('orders.payment.return', ['order' => $order, 'result' => 'cancelled']))
        ->assertRedirect(route('orders.show', $order))
        ->assertSessionHas('payment_outcome', 'cancelled')
        ->assertSessionHas('payment_cancelled', true)
        ->assertSessionHas('toast', [
            'type' => 'info',
            'title' => __('payments.toasts.cancelled_title'),
            'message' => __('payments.return_outcome.cancelled'),
        ]);

    expect($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Processing)
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Processing);

    $this->post(route('orders.payment', $order))
        ->assertRedirect('https://checkout.stripe.test/existing')
        ->assertSessionHas('toast', [
            'type' => 'success',
            'title' => __('payments.toasts.initiated_title'),
            'message' => __('payments.toasts.initiated_message'),
        ]);

    expect(PaymentAttempt::query()->count())->toBe(1);
});

it('prevents another customer from reading or returning a payment result', function () {
    $owner = User::factory()->create();
    $customer = User::factory()->create();
    $order = Order::factory()->for($owner)->create();

    $this->actingAs($customer, 'web')
        ->get(route('orders.payment.return', ['order' => $order, 'result' => 'returned']))
        ->assertForbidden();
});

it('refreshes the latest payment attempt from Stripe for the customer', function () {
    Notification::fake();
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['total_amount' => 7100, 'currency' => 'USD']);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['gateway']->update(['code' => 'stripe', 'is_active' => true]);
    $records['attempt']->forceFill([
        'gateway_reference' => 'cs_refresh_paid',
        'checkout_url' => 'https://checkout.stripe.test/refresh',
    ])->save();
    $gateway = new FakePaymentGateway;
    $gateway->retrieveCheckoutSessionHandler = fn (string $providerReference): CheckoutSessionResult => new CheckoutSessionResult(
        retrieved: true,
        status: PaymentAttemptStatus::Succeeded,
        sessionStatus: 'complete',
        checkoutUrl: 'https://checkout.stripe.test/refresh',
        providerReference: $providerReference,
        amountMinor: 7100,
        currency: 'USD',
        metadata: [
            'order_id' => (string) $order->getKey(),
            'payment_id' => (string) $records['payment']->getKey(),
            'payment_attempt_id' => (string) $records['attempt']->getKey(),
        ],
        paymentIntentReference: 'pi_refresh_paid',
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

    expect(session('payment_outcome'))->toBe('succeeded')
        ->and(session('toast'))->toBe([
            'type' => 'success',
            'title' => __('payments.toasts.succeeded_title'),
            'message' => __('payments.return_outcome.succeeded'),
        ])
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($order->fresh()->paid_at)->not->toBeNull()
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Succeeded)
        ->and($records['attempt']->fresh()->response_data['payment_intent_reference'])->toBe('pi_refresh_paid');

    Notification::assertSentToOnce($customer, PaymentSucceededNotification::class);
});

it('preserves local payment state when a refreshed Stripe session does not match', function () {
    Notification::fake();
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['total_amount' => 3600, 'currency' => 'USD']);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['gateway']->update(['code' => 'stripe', 'is_active' => true]);
    $records['attempt']->forceFill([
        'gateway_reference' => 'cs_refresh_mismatch',
        'checkout_url' => 'https://checkout.stripe.test/mismatch',
    ])->save();
    $gateway = new FakePaymentGateway;
    $gateway->retrieveCheckoutSessionHandler = fn (string $providerReference): CheckoutSessionResult => new CheckoutSessionResult(
        retrieved: true,
        status: PaymentAttemptStatus::Succeeded,
        sessionStatus: 'complete',
        providerReference: $providerReference,
        amountMinor: 3601,
        currency: 'USD',
        metadata: [
            'order_id' => (string) $order->getKey(),
            'payment_id' => (string) $records['payment']->getKey(),
            'payment_attempt_id' => (string) $records['attempt']->getKey(),
        ],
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

    expect(session('payment_error'))->toBe(__('payments.payment_status_unverifiable'))
        ->and(session('toast'))->toBe([
            'type' => 'error',
            'title' => __('payments.toasts.error_title'),
            'message' => __('payments.payment_status_unverifiable'),
        ])
        ->and(session()->has('payment_outcome'))->toBeFalse()
        ->and($order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Processing)
        ->and($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Processing);

    Notification::assertNothingSent();
});

it('polls local payment status without contacting the provider and redirects on terminal state', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create();
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['gateway']->update(['code' => 'stripe', 'is_active' => true]);
    $records['attempt']->forceFill([
        'gateway_reference' => 'cs_poll_local',
        'checkout_url' => 'https://checkout.stripe.test/poll',
    ])->save();

    $gateway = new FakePaymentGateway;
    $gateway->retrieveCheckoutSessionHandler = function (): CheckoutSessionResult {
        throw new RuntimeException('Polling must not contact the payment provider.');
    };
    app()->instance(PaymentGateway::class, $gateway);
    app()->instance(FakePaymentGateway::class, $gateway);
    config([
        'payment.default_gateway' => 'stripe',
        'payment.gateway_adapters.stripe' => FakePaymentGateway::class,
    ]);

    $component = Livewire::actingAs($customer, 'web')
        ->test(PaymentStatusRefresh::class, ['orderId' => $order->getKey(), 'layout' => 'full'])
        ->assertSee('wire:poll.3s="pollStatus"', false)
        ->assertSee(__('payments.return_verifying'));

    $component->call('pollStatus')
        ->assertNoRedirect()
        ->assertSet('polling', true)
        ->assertSet('pollAttempts', 1);

    $records['attempt']->forceFill(['status' => PaymentAttemptStatus::Succeeded])->save();
    $records['payment']->forceFill(['status' => PaymentStatus::Succeeded, 'paid_at' => now()])->save();
    $order->forceFill(['status' => OrderStatus::Paid, 'paid_at' => now()])->save();

    $component->call('pollStatus')
        ->assertRedirect(route('orders.show', $order));

    expect(session('payment_outcome'))->toBe('succeeded')
        ->and(session('toast'))->toBe([
            'type' => 'success',
            'title' => __('payments.toasts.succeeded_title'),
            'message' => __('payments.return_outcome.succeeded'),
        ])
        ->and($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Succeeded);
});

it('stops automatic polling after a reasonable timeout while keeping manual refresh available', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create();
    OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);

    $component = Livewire::actingAs($customer, 'web')
        ->test(PaymentStatusRefresh::class, ['orderId' => $order->getKey(), 'layout' => 'full']);

    for ($attempt = 1; $attempt <= 20; $attempt++) {
        $component->call('pollStatus');
    }

    $component->assertSet('polling', false)
        ->assertSet('pollTimedOut', true)
        ->assertSet('pollAttempts', 20)
        ->assertSee(__('payments.return_poll_timeout'))
        ->assertSee('wire:click="refresh"', false)
        ->assertDontSee('wire:poll.3s="pollStatus"', false);
});

it('throttles repeated manual payment status refreshes', function () {
    Notification::fake();
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['total_amount' => 4800, 'currency' => 'USD']);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['gateway']->update(['code' => 'stripe', 'is_active' => true]);
    $records['attempt']->forceFill([
        'gateway_reference' => 'cs_refresh_throttle',
        'checkout_url' => 'https://checkout.stripe.test/throttle',
    ])->save();

    $providerCalls = 0;
    $gateway = new FakePaymentGateway;
    $gateway->retrieveCheckoutSessionHandler = function (string $providerReference) use (&$providerCalls, $order, $records): CheckoutSessionResult {
        $providerCalls++;

        return new CheckoutSessionResult(
            retrieved: true,
            status: PaymentAttemptStatus::Processing,
            sessionStatus: 'open',
            checkoutUrl: 'https://checkout.stripe.test/throttle',
            providerReference: $providerReference,
            amountMinor: 4800,
            currency: 'USD',
            metadata: [
                'order_id' => (string) $order->getKey(),
                'payment_id' => (string) $records['payment']->getKey(),
                'payment_attempt_id' => (string) $records['attempt']->getKey(),
            ],
        );
    };
    app()->instance(PaymentGateway::class, $gateway);
    app()->instance(FakePaymentGateway::class, $gateway);
    config([
        'payment.default_gateway' => 'stripe',
        'payment.gateway_adapters.stripe' => FakePaymentGateway::class,
    ]);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        Livewire::actingAs($customer, 'web')
            ->test(PaymentStatusRefresh::class, ['orderId' => $order->getKey()])
            ->call('refresh')
            ->assertRedirect(route('orders.show', $order));
    }

    expect($providerCalls)->toBe(5);

    Livewire::actingAs($customer, 'web')
        ->test(PaymentStatusRefresh::class, ['orderId' => $order->getKey()])
        ->call('refresh')
        ->assertRedirect(route('orders.show', $order));

    expect($providerCalls)->toBe(5)
        ->and(session('payment_error'))->toContain('تم إجراء تحديثات كثيرة خلال وقت قصير')
        ->and(session('toast'))->toBe([
            'type' => 'error',
            'title' => __('payments.toasts.error_title'),
            'message' => session('payment_error'),
        ])
        ->and($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Processing);
});

it('prevents another customer from refreshing or viewing an order payment status', function () {
    $owner = User::factory()->create();
    $customer = User::factory()->create();
    $order = Order::factory()->for($owner)->create();
    OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);

    Livewire::actingAs($customer, 'web')
        ->test(PaymentStatusRefresh::class, ['orderId' => $order->getKey()])
        ->assertStatus(404);

    $this->actingAs($customer, 'web')
        ->get(route('orders.show', $order))
        ->assertNotFound();
});

it('renders a Livewire payment status refresh button with a loading state', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create();
    OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);

    $this->actingAs($customer, 'web')
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee('wire:click="refresh"', false)
        ->assertSee('wire:loading.remove.inline-flex', false)
        ->assertSee('wire:loading.inline-flex', false)
        ->assertSee(__('payments.return_refresh'))
        ->assertSee(__('payments.return_refreshing'));
});
