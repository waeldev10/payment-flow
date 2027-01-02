<?php

use App\Contracts\Notifications\NotificationDelivery;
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
use App\Enums\WebhookEventStatus;
use App\Exceptions\PaymentGatewayConfigurationException;
use App\Gateways\Stripe\StripeGateway;
use App\Mail\OrderPaidMail;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\PaymentGateway as PaymentGatewayRecord;
use App\Models\User;
use App\Notifications\PaymentExpiredNotification;
use App\Notifications\PaymentSucceededNotification;
use App\Services\Payments\InitiatePaymentService;
use App\Services\Payments\PaymentNotificationService;
use App\Services\Payments\ProcessStripeWebhookService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Stripe\ApiRequestor;
use Stripe\Exception\ApiConnectionException;
use Stripe\HttpClient\ClientInterface;
use Tests\Support\FakePaymentGateway;
use Tests\Support\OrderTestHelpers;

function configuredStripeGateway(): PaymentGatewayRecord
{
    return PaymentGatewayRecord::query()->create([
        'code' => 'stripe',
        'name' => 'Stripe',
        'is_active' => true,
        'supported_currencies' => ['USD', 'SAR', 'YER'],
        'settings' => null,
    ]);
}

it('initiates a customer checkout using trusted order totals and reuses the same unresolved attempt', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create([
        'total_amount' => 15499,
        'currency' => 'SAR',
    ]);
    OrderTestHelpers::createOrderItem($order, 'Order snapshot', 15499);
    configuredStripeGateway();

    $capturedRequest = null;
    $gateway = new FakePaymentGateway;
    $gateway->createCheckoutSessionHandler = function (CheckoutSessionRequest $request) use (&$capturedRequest): PaymentResult {
        $capturedRequest = $request;

        return new PaymentResult(true, providerReference: 'cs_test_safe', checkoutUrl: 'https://checkout.stripe.test/session');
    };
    $gateway->retrieveCheckoutSessionHandler = function (string $providerReference) use (&$capturedRequest): CheckoutSessionResult {
        if (! $capturedRequest instanceof CheckoutSessionRequest) {
            throw new RuntimeException('Checkout request was not captured.');
        }

        return new CheckoutSessionResult(
            retrieved: true,
            status: PaymentAttemptStatus::Processing,
            sessionStatus: 'open',
            checkoutUrl: 'https://checkout.stripe.test/session',
            providerReference: $providerReference,
            amountMinor: $capturedRequest->amountMinor,
            currency: $capturedRequest->currency,
            metadata: $capturedRequest->metadata,
        );
    };
    app()->instance(PaymentGateway::class, $gateway);
    app()->instance(FakePaymentGateway::class, $gateway);
    config([
        'payment.default_gateway' => 'stripe',
        'payment.gateway_adapters.stripe' => FakePaymentGateway::class,
    ]);

    $this->actingAs($customer, 'web')
        ->post(route('orders.payment', $order), ['amount' => 1, 'currency' => 'YER'])
        ->assertRedirect('https://checkout.stripe.test/session')
        ->assertSessionHas('toast', [
            'type' => 'success',
            'title' => __('payments.toasts.initiated_title'),
            'message' => __('payments.toasts.initiated_message'),
        ]);

    $attempt = PaymentAttempt::query()->with('payment')->sole();
    expect($capturedRequest?->amountMinor)->toBe(15499)
        ->and($capturedRequest?->currency)->toBe('SAR')
        ->and($capturedRequest?->metadata['order_id'])->toBe((string) $order->getKey())
        ->and($attempt->payment->amount)->toBe(15499)
        ->and($attempt->payment->currency)->toBe('SAR')
        ->and($attempt->status)->toBe(PaymentAttemptStatus::Processing);

    $firstIdempotencyKey = $attempt->idempotency_key;
    $this->post(route('orders.payment', $order))->assertRedirect('https://checkout.stripe.test/session');

    expect(PaymentAttempt::query()->count())->toBe(1)
        ->and(PaymentAttempt::query()->sole()->idempotency_key)->toBe($firstIdempotencyKey);
});

it('rejects guest and cross-customer payment attempts and does not pay ineligible orders', function () {
    $owner = User::factory()->create();
    $customer = User::factory()->create();
    $order = Order::factory()->for($owner)->create();
    configuredStripeGateway();
    $gateway = new class implements PaymentGateway
    {
        public function gatewayCode(): string
        {
            return 'stripe';
        }

        public function capabilities(): GatewayCapabilities
        {
            return new GatewayCapabilities(true, ['cards'], ['USD', 'SAR', 'YER']);
        }

        public function createCheckoutSession(CheckoutSessionRequest $request): PaymentResult
        {
            return new PaymentResult(true, providerReference: 'cs_test_never_used', checkoutUrl: 'https://checkout.stripe.test');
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

    $this->post(route('orders.payment', $order))->assertRedirect(route('login'));

    $this->actingAs($customer, 'web')->post(route('orders.payment', $order))->assertForbidden();

    $paidOrder = Order::factory()->for($customer)->create(['status' => OrderStatus::Paid]);
    $this->post(route('orders.payment', $paidOrder))
        ->assertSessionHas('payment_error')
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'error'
            && $toast['title'] === __('payments.toasts.error_title')
            && $toast['message'] === session('payment_error'));

    expect(Payment::query()->count())->toBe(0);
});

it('returns a safe configuration error before creating financial records when Stripe is unavailable', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create();
    OrderTestHelpers::createOrderItem($order);

    $gateway = new class implements PaymentGateway
    {
        public function gatewayCode(): string
        {
            return 'stripe';
        }

        public function capabilities(): GatewayCapabilities
        {
            return new GatewayCapabilities(false, [], []);
        }

        public function createCheckoutSession(CheckoutSessionRequest $request): PaymentResult
        {
            throw new RuntimeException('Must not call an unavailable gateway.');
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

    expect(fn () => app(InitiatePaymentService::class)->handle((string) $order->getKey(), $customer))
        ->toThrow(PaymentGatewayConfigurationException::class);
    expect(Payment::query()->count())->toBe(0);
});

it('keeps a timed out checkout attempt processing and reuses its idempotency key', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create();
    OrderTestHelpers::createOrderItem($order);
    configuredStripeGateway();

    $gateway = new class implements PaymentGateway
    {
        public array $keys = [];

        public function gatewayCode(): string
        {
            return 'stripe';
        }

        public function capabilities(): GatewayCapabilities
        {
            return new GatewayCapabilities(true, ['cards'], ['USD', 'SAR', 'YER']);
        }

        public function createCheckoutSession(CheckoutSessionRequest $request): PaymentResult
        {
            $this->keys[] = $request->idempotencyKey;

            return new PaymentResult(false, uncertain: true, errorCode: 'provider_timeout', errorMessage: 'Safe timeout.');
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

    $this->actingAs($customer, 'web')
        ->post(route('orders.payment', $order))
        ->assertSessionHas('payment_pending')
        ->assertSessionHas('toast', [
            'type' => 'info',
            'title' => __('payments.toasts.pending_title'),
            'message' => __('payments.toasts.pending_message'),
        ]);
    $this->post(route('orders.payment', $order))->assertSessionHas('payment_pending');

    expect(PaymentAttempt::query()->count())->toBe(1)
        ->and(PaymentAttempt::query()->sole()->status)->toBe(PaymentAttemptStatus::Processing)
        ->and($gateway->keys)->toHaveCount(2)
        ->and($gateway->keys[0])->toBe($gateway->keys[1]);
});

it('reuses an existing checkout attempt after its gateway is disabled', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create();
    OrderTestHelpers::createOrderItem($order);
    $gatewayRecord = configuredStripeGateway();
    $gatewayRecord->update(['is_active' => false]);
    $payment = Payment::query()->create([
        'order_id' => $order->getKey(),
        'payment_number' => 'PAY-DISABLED-REUSE',
        'amount' => $order->total_amount,
        'currency' => $order->currency,
        'status' => PaymentStatus::Processing,
    ]);
    $attempt = PaymentAttempt::query()->create([
        'payment_id' => $payment->getKey(),
        'gateway_id' => $gatewayRecord->getKey(),
        'attempt_number' => 1,
        'status' => PaymentAttemptStatus::Processing,
        'idempotency_key' => 'idem-disabled-existing',
        'checkout_url' => 'https://checkout.stripe.test/already-created',
    ]);

    $gateway = new class implements PaymentGateway
    {
        public function gatewayCode(): string
        {
            return 'stripe';
        }

        public function capabilities(): GatewayCapabilities
        {
            return new GatewayCapabilities(false, [], []);
        }

        public function createCheckoutSession(CheckoutSessionRequest $request): PaymentResult
        {
            throw new RuntimeException('An existing attempt must not create another session.');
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

    expect(app(InitiatePaymentService::class)->handle((string) $order->getKey(), $customer)->is($attempt))
        ->toBeTrue()
        ->and($attempt->fresh()->checkout_url)
        ->toBe('https://checkout.stripe.test/already-created');
});

it('processes a verified successful webhook once, updates payment and order, and queues one safe in-app notification', function () {
    Notification::fake();
    Mail::fake();

    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['total_amount' => 8200, 'currency' => 'USD']);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $gateway = $records['gateway'];
    $gateway->update(['code' => 'stripe']);
    $records['attempt']->update(['gateway_reference' => 'cs_test_order']);

    $result = new WebhookResult(
        eventId: 'evt_test_paid_once',
        eventType: 'checkout.session.completed',
        paymentReference: 'cs_test_order',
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
    $event = $processor->handle($gateway, $result);
    $processor->handle($gateway, $result);

    expect($event->fresh()->status)->toBe(WebhookEventStatus::Processed)
        ->and($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Succeeded)
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($order->fresh()->paid_at)->not->toBeNull();

    Notification::assertSentToOnce($customer, PaymentSucceededNotification::class);
    $notification = Notification::sent($customer, PaymentSucceededNotification::class)->first();
    expect($notification)->toBeInstanceOf(PaymentSucceededNotification::class)
        ->and($notification->via($customer))->toBe(['database'])
        ->and($notification->amount)->toBe(8200)
        ->and($notification->currency)->toBe('USD')
        ->and($notification->toArray(new AnonymousNotifiable))->not->toHaveKeys(['secret', 'payload', 'card_number', 'cvv']);

    Mail::assertQueuedOnce(OrderPaidMail::class);
    Mail::assertNothingSent();
});

it('accepts a signed Stripe webhook through the CSRF-exempt endpoint and rejects invalid signatures', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['total_amount' => 4200, 'currency' => 'USD']);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['gateway']->update(['code' => 'stripe']);
    $records['attempt']->update(['gateway_reference' => 'cs_test_endpoint']);
    $secret = 'whsec_endpoint_placeholder';
    config(['services.stripe.webhook_secret' => $secret]);
    $payload = json_encode([
        'id' => 'evt_test_endpoint',
        'object' => 'event',
        'type' => 'checkout.session.completed',
        'livemode' => false,
        'data' => ['object' => [
            'id' => 'cs_test_endpoint',
            'object' => 'checkout.session',
            'payment_status' => 'paid',
            'amount_total' => 4200,
            'currency' => 'usd',
            'metadata' => [
                'order_id' => (string) $order->getKey(),
                'payment_id' => (string) $records['payment']->getKey(),
                'payment_attempt_id' => (string) $records['attempt']->getKey(),
            ],
        ]],
    ], JSON_THROW_ON_ERROR);
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

    $this->call('POST', route('webhooks.stripe'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
    ], $payload)->assertOk()->assertJson(['received' => true]);

    expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Succeeded);

    $this->call('POST', route('webhooks.stripe'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => 't=1,v1=invalid',
    ], $payload)->assertBadRequest();
});

it('does not regress a succeeded payment after a late failure webhook', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['status' => OrderStatus::Paid, 'paid_at' => now()]);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Succeeded, PaymentAttemptStatus::Succeeded);
    $records['gateway']->update(['code' => 'stripe']);

    $event = app(ProcessStripeWebhookService::class)->handle($records['gateway'], new WebhookResult(
        eventId: 'evt_test_late_failure',
        eventType: 'checkout.session.async_payment_failed',
        paymentReference: $records['attempt']->gateway_reference,
        paymentStatus: PaymentAttemptStatus::Failed,
        amountMinor: $records['payment']->amount,
        currency: $records['payment']->currency,
    ));

    expect($event->fresh()->status)->toBe(WebhookEventStatus::Processed)
        ->and($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Succeeded)
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid);
});

it('restricts dashboard payment data to administrators and omits stored provider payloads', function () {
    $customer = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $order = Order::factory()->for($customer)->create();
    $records = OrderTestHelpers::attachPaymentAttempt($order);
    $records['gateway']->update(['code' => 'stripe']);
    $records['attempt']->forceFill([
        'gateway_reference' => 'cs_test_dashboard_safe',
        'request_data' => ['api_secret' => 'never-show-this'],
        'response_data' => ['private_provider_data' => 'never-render-this'],
    ])->save();

    $this->actingAs($customer, 'web')
        ->get(route('dashboard.payments.index'))
        ->assertRedirect(route('admin.login'));

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.payments.index'))
        ->assertOk()
        ->assertDontSee('cs_test_dashboard_safe')
        ->assertSee($order->order_number)
        ->assertSee($order->customer_email)
        ->assertDontSee('never-show-this')
        ->assertDontSee('never-render-this');

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.payments.show', $records['payment']))
        ->assertOk()
        ->assertSee('cs_test_dashboard_safe')
        ->assertDontSee('never-show-this')
        ->assertDontSee('never-render-this');
});

it('returns only an owner payment resource from the versioned API', function () {
    $customer = User::factory()->create();
    $other = User::factory()->create();
    $order = Order::factory()->for($customer)->create();
    $otherOrder = Order::factory()->for($other)->create();
    $records = OrderTestHelpers::attachPaymentAttempt($order);
    $records['gateway']->update(['code' => 'stripe']);
    $records['attempt']->forceFill([
        'checkout_url' => 'https://checkout.stripe.test/owner-only',
        'request_data' => ['secret_key' => 'never-return-this'],
        'response_data' => ['card_number' => 'never-return-this-either'],
    ])->save();

    $this->actingAs($customer, 'sanctum')
        ->getJson(route('api.v1.orders.payment.show', $order))
        ->assertOk()
        ->assertJsonPath('data.amount', $order->total_amount)
        ->assertJsonPath('data.attempt.checkout_url', 'https://checkout.stripe.test/owner-only')
        ->assertDontSee('never-return-this')
        ->assertDontSee('never-return-this-either');

    $this->getJson(route('api.v1.orders.payment.show', $otherOrder))->assertForbidden();
});

it('maps hosted checkout creation through the official Stripe SDK with the application idempotency key', function () {
    config([
        'services.stripe.mode' => 'sandbox',
        'services.stripe.secret' => 'sk_test_placeholder',
        'services.stripe.webhook_secret' => 'whsec_placeholder',
    ]);

    $client = new class implements ClientInterface
    {
        public array $params = [];

        public array $headers = [];

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
        {
            $this->params = $params;
            $this->headers = $headers;

            return [json_encode(['id' => 'cs_test_fake', 'url' => 'https://checkout.stripe.test/fake']), 200, []];
        }
    };
    ApiRequestor::setHttpClient($client);

    try {
        $request = new CheckoutSessionRequest(
            amountMinor: 12550,
            currency: 'SAR',
            paymentReference: 'PAY-test',
            idempotencyKey: 'idem-application-test',
            customerEmail: 'customer@example.test',
            returnUrl: 'https://example.test/return',
            cancelUrl: 'https://example.test/cancel',
            metadata: ['order_id' => 'order-ulid'],
        );
        $result = app(StripeGateway::class)->createCheckoutSession($request);

        expect($result->accepted)->toBeTrue()
            ->and($result->providerReference)->toBe('cs_test_fake')
            ->and($result->toArray())->not->toHaveKeys(['secret_key', 'card_number', 'cvv'])
            ->and($client->params['line_items'][0]['price_data']['unit_amount'])->toBe(12550)
            ->and($client->params['line_items'][0]['price_data']['currency'])->toBe('sar')
            ->and($client->params['payment_method_types'] ?? null)->toBeNull()
            ->and(collect($client->headers)->first(fn (string $header): bool => str_starts_with($header, 'Idempotency-Key:')))->toContain('idem-application-test')
            ->and($client->params['metadata'])->toBe(['order_id' => 'order-ulid'])
            ->and($client->params['payment_intent_data']['metadata'])->toBe($request->metadata);
    } finally {
        ApiRequestor::setHttpClient(null);
    }
});

it('treats Stripe connection timeouts as uncertain without exposing provider internals', function () {
    config([
        'services.stripe.mode' => 'sandbox',
        'services.stripe.secret' => 'sk_test_placeholder',
        'services.stripe.webhook_secret' => 'whsec_placeholder',
    ]);
    $client = new class implements ClientInterface
    {
        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
        {
            throw new ApiConnectionException('private transport detail');
        }
    };
    ApiRequestor::setHttpClient($client);

    try {
        $result = app(StripeGateway::class)->createCheckoutSession(new CheckoutSessionRequest(
            amountMinor: 1000,
            currency: 'USD',
            paymentReference: 'PAY-timeout',
            idempotencyKey: 'idem-timeout-test',
            customerEmail: 'customer@example.test',
            returnUrl: 'https://example.test/return',
            cancelUrl: 'https://example.test/cancel',
        ));

        expect($result->accepted)->toBeFalse()
            ->and($result->uncertain)->toBeTrue()
            ->and($result->errorCode)->toBe('provider_timeout')
            ->and($result->errorMessage)->not->toContain('private transport detail');
    } finally {
        ApiRequestor::setHttpClient(null);
    }
});

it('normalizes Stripe request rejection into a safe definite failure', function () {
    config([
        'services.stripe.mode' => 'sandbox',
        'services.stripe.secret' => 'sk_test_placeholder',
        'services.stripe.webhook_secret' => 'whsec_placeholder',
    ]);
    $client = new class implements ClientInterface
    {
        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
        {
            return [json_encode(['error' => ['type' => 'invalid_request_error', 'message' => 'private Stripe response']]), 400, []];
        }
    };
    ApiRequestor::setHttpClient($client);

    try {
        $result = app(StripeGateway::class)->createCheckoutSession(new CheckoutSessionRequest(
            amountMinor: 1000,
            currency: 'USD',
            paymentReference: 'PAY-rejected',
            idempotencyKey: 'idem-rejected-test',
            customerEmail: 'customer@example.test',
            returnUrl: 'https://example.test/return',
            cancelUrl: 'https://example.test/cancel',
        ));

        expect($result->accepted)->toBeFalse()
            ->and($result->uncertain)->toBeFalse()
            ->and($result->errorCode)->toBe('provider_rejected')
            ->and($result->errorMessage)->not->toContain('private Stripe response');
    } finally {
        ApiRequestor::setHttpClient(null);
    }
});

it('queues customer payment notices through the Laravel database channel with safe content', function () {
    $notification = new PaymentSucceededNotification(
        orderId: '01J00000000000000000000000',
        orderNumber: 'ORD-SAFE-100',
        paymentNumber: 'PAY-SAFE-100',
        amount: 12999,
        currency: 'USD',
    );

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->via(new AnonymousNotifiable))->toBe(['database'])
        ->and($notification->toArray(new AnonymousNotifiable))->toHaveKeys(['order_number', 'payment_number', 'amount', 'currency', 'status'])
        ->and($notification->toArray(new AnonymousNotifiable))->not->toHaveKeys(['secret', 'provider_payload', 'card_number', 'cvv']);
});

it('verifies a Stripe signature and normalizes only the supported checkout event fields', function () {
    $secret = 'whsec_test_placeholder';
    config(['services.stripe.webhook_secret' => $secret]);
    $payload = json_encode([
        'id' => 'evt_test_normalized',
        'object' => 'event',
        'type' => 'checkout.session.completed',
        'data' => ['object' => [
            'id' => 'cs_test_normalized',
            'object' => 'checkout.session',
            'payment_status' => 'paid',
            'amount_total' => 2250,
            'currency' => 'usd',
            'payment_intent' => 'pi_test_normalized',
            'metadata' => [
                'order_id' => 'order-ulid',
                'payment_id' => 'payment-ulid',
                'payment_attempt_id' => 'attempt-ulid',
                'unsafe' => 'discard-this',
            ],
        ]],
    ], JSON_THROW_ON_ERROR);
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
    $headers = ['stripe-signature' => "t={$timestamp},v1={$signature}"];
    $gateway = app(StripeGateway::class);

    expect($gateway->verifyWebhookSignature($payload, $headers))->toBeTrue()
        ->and($gateway->verifyWebhookSignature($payload.' ', $headers))->toBeFalse();

    $result = $gateway->parseVerifiedWebhook($payload, $headers);
    expect($result->eventId)->toBe('evt_test_normalized')
        ->and($result->paymentStatus)->toBe(PaymentAttemptStatus::Succeeded)
        ->and($result->amountMinor)->toBe(2250)
        ->and($result->currency)->toBe('USD')
        ->and($result->metadata)->toHaveKeys(['order_id', 'payment_id', 'payment_attempt_id'])
        ->and($result->metadata)->not->toHaveKey('unsafe');
});

it('replaces an expired Stripe checkout attempt only after verifying its provider status', function () {
    Notification::fake();
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['total_amount' => 5000, 'currency' => 'USD']);
    OrderTestHelpers::createOrderItem($order, 'Order snapshot', 5000);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['gateway']->update(['code' => 'stripe', 'is_active' => true]);
    $records['attempt']->forceFill([
        'gateway_reference' => 'cs_old_expired',
        'checkout_url' => 'https://checkout.stripe.test/old',
    ])->save();
    $metadata = [
        'order_id' => (string) $order->getKey(),
        'payment_id' => (string) $records['payment']->getKey(),
        'payment_attempt_id' => (string) $records['attempt']->getKey(),
    ];
    $retrievedReferences = [];
    $createCalls = 0;
    $gateway = new FakePaymentGateway;
    $gateway->retrieveCheckoutSessionHandler = function (string $providerReference) use (&$retrievedReferences, $metadata): CheckoutSessionResult {
        $retrievedReferences[] = $providerReference;

        return new CheckoutSessionResult(
            retrieved: true,
            status: PaymentAttemptStatus::Expired,
            sessionStatus: 'expired',
            checkoutUrl: 'https://checkout.stripe.test/old',
            providerReference: $providerReference,
            amountMinor: 5000,
            currency: 'USD',
            metadata: $metadata,
        );
    };
    $gateway->createCheckoutSessionHandler = function () use (&$createCalls): PaymentResult {
        $createCalls++;

        return new PaymentResult(
            accepted: true,
            providerReference: 'cs_replacement',
            checkoutUrl: 'https://checkout.stripe.test/replacement',
        );
    };
    app()->instance(PaymentGateway::class, $gateway);
    app()->instance(FakePaymentGateway::class, $gateway);
    config([
        'payment.default_gateway' => 'stripe',
        'payment.gateway_adapters.stripe' => FakePaymentGateway::class,
    ]);

    $this->actingAs($customer, 'web')
        ->post(route('orders.payment', $order))
        ->assertRedirect('https://checkout.stripe.test/replacement');

    $attempts = PaymentAttempt::query()->where('payment_id', $records['payment']->getKey())->orderBy('attempt_number')->get();

    expect($retrievedReferences)->toBe(['cs_old_expired'])
        ->and($createCalls)->toBe(1)
        ->and($attempts)->toHaveCount(2)
        ->and($attempts[0]->status)->toBe(PaymentAttemptStatus::Expired)
        ->and($attempts[1]->status)->toBe(PaymentAttemptStatus::Processing)
        ->and($attempts[1]->attempt_number)->toBe(2)
        ->and($attempts[1]->gateway_reference)->toBe('cs_replacement')
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Processing)
        ->and($order->fresh()->status)->toBe(OrderStatus::Pending);

    Notification::assertSentTo($customer, PaymentExpiredNotification::class);
});

it('marks the order paid when Continue Payment verifies a completed Stripe session', function () {
    Notification::fake();
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['total_amount' => 6100, 'currency' => 'USD']);
    OrderTestHelpers::createOrderItem($order, 'Order snapshot', 6100);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['gateway']->update(['code' => 'stripe', 'is_active' => true]);
    $records['attempt']->forceFill([
        'gateway_reference' => 'cs_paid_continue',
        'checkout_url' => 'https://checkout.stripe.test/paid',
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
        checkoutUrl: 'https://checkout.stripe.test/paid',
        providerReference: $providerReference,
        amountMinor: 6100,
        currency: 'USD',
        metadata: $metadata,
    );
    $gateway->createCheckoutSessionHandler = function (): PaymentResult {
        throw new RuntimeException('A verified paid attempt must not create another session.');
    };
    app()->instance(PaymentGateway::class, $gateway);
    app()->instance(FakePaymentGateway::class, $gateway);
    config([
        'payment.default_gateway' => 'stripe',
        'payment.gateway_adapters.stripe' => FakePaymentGateway::class,
    ]);

    $this->actingAs($customer, 'web')
        ->post(route('orders.payment', $order))
        ->assertRedirect(route('orders.show', $order))
        ->assertSessionHas('payment_outcome', 'succeeded')
        ->assertSessionHas('toast', [
            'type' => 'success',
            'title' => __('payments.toasts.succeeded_title'),
            'message' => __('payments.return_outcome.succeeded'),
        ]);

    expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($order->fresh()->paid_at)->not->toBeNull()
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Succeeded)
        ->and(PaymentAttempt::query()->count())->toBe(1);

    Notification::assertSentToOnce($customer, PaymentSucceededNotification::class);
});

it('keeps a completed but unpaid Stripe session processing without starting another attempt', function () {
    Notification::fake();
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['total_amount' => 5200, 'currency' => 'USD']);
    OrderTestHelpers::createOrderItem($order, 'Order snapshot', 5200);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['gateway']->update(['code' => 'stripe', 'is_active' => true]);
    $records['attempt']->forceFill([
        'gateway_reference' => 'cs_complete_unpaid',
        'checkout_url' => 'https://checkout.stripe.test/unpaid',
    ])->save();
    $metadata = [
        'order_id' => (string) $order->getKey(),
        'payment_id' => (string) $records['payment']->getKey(),
        'payment_attempt_id' => (string) $records['attempt']->getKey(),
    ];
    $gateway = new FakePaymentGateway;
    $gateway->retrieveCheckoutSessionHandler = fn (string $providerReference): CheckoutSessionResult => new CheckoutSessionResult(
        retrieved: true,
        status: PaymentAttemptStatus::Processing,
        sessionStatus: 'complete',
        providerReference: $providerReference,
        amountMinor: 5200,
        currency: 'USD',
        metadata: $metadata,
    );
    $gateway->createCheckoutSessionHandler = function (): PaymentResult {
        throw new RuntimeException('An unverified complete session must not create another attempt.');
    };
    app()->instance(PaymentGateway::class, $gateway);
    app()->instance(FakePaymentGateway::class, $gateway);
    config([
        'payment.default_gateway' => 'stripe',
        'payment.gateway_adapters.stripe' => FakePaymentGateway::class,
    ]);

    $this->actingAs($customer, 'web')
        ->post(route('orders.payment', $order))
        ->assertRedirect(route('orders.show', $order))
        ->assertSessionHas('payment_error', __('payments.payment_pending'))
        ->assertSessionHas('toast', fn (array $toast): bool => $toast['type'] === 'error'
            && $toast['title'] === __('payments.toasts.error_title')
            && $toast['message'] === __('payments.payment_pending'))
        ->assertSessionMissing('payment_outcome');

    expect($order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Processing)
        ->and($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Processing)
        ->and(PaymentAttempt::query()->count())->toBe(1);
});

it('preserves the existing attempt when Stripe status retrieval is unavailable', function () {
    Notification::fake();
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['total_amount' => 4300, 'currency' => 'USD']);
    OrderTestHelpers::createOrderItem($order, 'Order snapshot', 4300);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['gateway']->update(['code' => 'stripe', 'is_active' => true]);
    $records['attempt']->forceFill([
        'gateway_reference' => 'cs_unavailable',
        'checkout_url' => 'https://checkout.stripe.test/unavailable',
    ])->save();
    $gateway = new FakePaymentGateway;
    $gateway->retrieveCheckoutSessionHandler = fn (): CheckoutSessionResult => new CheckoutSessionResult(
        retrieved: false,
        errorCode: 'provider_timeout',
        errorMessage: __('payments.provider_status_unavailable'),
    );
    $gateway->createCheckoutSessionHandler = function (): PaymentResult {
        throw new RuntimeException('An unverified attempt must not create another session.');
    };
    app()->instance(PaymentGateway::class, $gateway);
    app()->instance(FakePaymentGateway::class, $gateway);
    config([
        'payment.default_gateway' => 'stripe',
        'payment.gateway_adapters.stripe' => FakePaymentGateway::class,
    ]);

    $this->actingAs($customer, 'web')
        ->post(route('orders.payment', $order))
        ->assertRedirect(route('orders.show', $order))
        ->assertSessionHas('payment_error', __('payments.provider_status_unavailable'));

    expect($order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Processing)
        ->and($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Processing)
        ->and($records['attempt']->fresh()->checkout_url)->toBe('https://checkout.stripe.test/unavailable')
        ->and(PaymentAttempt::query()->count())->toBe(1);
});

it('retrieves and normalizes Stripe checkout session status through the official SDK', function () {
    config([
        'services.stripe.mode' => 'sandbox',
        'services.stripe.secret' => 'sk_test_placeholder',
        'services.stripe.webhook_secret' => 'whsec_placeholder',
    ]);
    $client = new class implements ClientInterface
    {
        public array $response = [];

        public bool $throw = false;

        public string $method = '';

        public string $absUrl = '';

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
        {
            $this->method = $method;
            $this->absUrl = $absUrl;

            if ($this->throw) {
                throw new ApiConnectionException('private transport detail');
            }

            return [json_encode($this->response), 200, []];
        }
    };
    ApiRequestor::setHttpClient($client);

    try {
        $gateway = app(StripeGateway::class);
        $client->response = [
            'id' => 'cs_test_retrieve',
            'object' => 'checkout.session',
            'status' => 'complete',
            'payment_status' => 'paid',
            'amount_total' => 5200,
            'currency' => 'usd',
            'url' => 'https://checkout.stripe.test/retrieve',
            'payment_intent' => 'pi_test_retrieve',
            'metadata' => [
                'order_id' => 'order-ulid',
                'payment_id' => 'payment-ulid',
                'payment_attempt_id' => 'attempt-ulid',
                'unsafe' => 'discard-this',
            ],
        ];

        $paid = $gateway->retrieveCheckoutSession('cs_test_retrieve');

        expect($paid->retrieved)->toBeTrue()
            ->and($paid->status)->toBe(PaymentAttemptStatus::Succeeded)
            ->and($paid->sessionStatus)->toBe('complete')
            ->and($paid->providerReference)->toBe('cs_test_retrieve')
            ->and($paid->amountMinor)->toBe(5200)
            ->and($paid->currency)->toBe('USD')
            ->and($paid->checkoutUrl)->toBe('https://checkout.stripe.test/retrieve')
            ->and($paid->paymentIntentReference)->toBe('pi_test_retrieve')
            ->and($paid->metadata)->not->toHaveKey('unsafe')
            ->and(strtoupper($client->method))->toBe('GET')
            ->and($client->absUrl)->toContain('/v1/checkout/sessions/cs_test_retrieve');

        $client->response = [
            'id' => 'cs_test_retrieve',
            'object' => 'checkout.session',
            'status' => 'expired',
            'payment_status' => 'unpaid',
            'amount_total' => 5200,
            'currency' => 'usd',
        ];
        $expired = $gateway->retrieveCheckoutSession('cs_test_retrieve');

        expect($expired->retrieved)->toBeTrue()
            ->and($expired->status)->toBe(PaymentAttemptStatus::Expired)
            ->and($expired->sessionStatus)->toBe('expired');

        $client->response = [
            'id' => 'cs_test_retrieve',
            'object' => 'checkout.session',
            'status' => 'complete',
            'payment_status' => 'unpaid',
            'amount_total' => 5200,
            'currency' => 'usd',
        ];
        $unpaid = $gateway->retrieveCheckoutSession('cs_test_retrieve');

        expect($unpaid->retrieved)->toBeTrue()
            ->and($unpaid->status)->toBe(PaymentAttemptStatus::Processing)
            ->and($unpaid->sessionStatus)->toBe('complete');

        $client->throw = true;
        $unavailable = $gateway->retrieveCheckoutSession('cs_test_retrieve');

        expect($unavailable->retrieved)->toBeFalse()
            ->and($unavailable->errorCode)->toBe('provider_timeout')
            ->and($unavailable->errorMessage)->toBe(__('payments.provider_status_unavailable'))
            ->and($unavailable->errorMessage)->not->toContain('private transport detail');
    } finally {
        ApiRequestor::setHttpClient(null);
    }
});

it('does not treat an unpaid async success webhook or a PaymentIntent failure as financial state changes', function () {
    $secret = 'whsec_async_intent_placeholder';
    config(['services.stripe.webhook_secret' => $secret]);
    $signed = function (array $event) use ($secret): array {
        $payload = json_encode($event, JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        return [$payload, ['stripe-signature' => "t={$timestamp},v1={$signature}"]];
    };
    $gateway = app(StripeGateway::class);

    [$asyncPayload, $asyncHeaders] = $signed([
        'id' => 'evt_async_unpaid',
        'object' => 'event',
        'type' => 'checkout.session.async_payment_succeeded',
        'data' => ['object' => [
            'id' => 'cs_async_unpaid',
            'object' => 'checkout.session',
            'payment_status' => 'unpaid',
            'amount_total' => 2400,
            'currency' => 'usd',
        ]],
    ]);
    $asyncResult = $gateway->parseVerifiedWebhook($asyncPayload, $asyncHeaders);

    expect($asyncResult->paymentStatus)->toBe(PaymentAttemptStatus::Processing);

    [$intentPayload, $intentHeaders] = $signed([
        'id' => 'evt_intent_failed',
        'object' => 'event',
        'type' => 'payment_intent.payment_failed',
        'data' => ['object' => [
            'id' => 'pi_intent_failed',
            'object' => 'payment_intent',
            'amount' => 2400,
            'currency' => 'usd',
            'metadata' => ['order_id' => 'order-ulid'],
        ]],
    ]);
    $intentResult = $gateway->parseVerifiedWebhook($intentPayload, $intentHeaders);

    expect($intentResult->eventType)->toBe('payment_intent.payment_failed')
        ->and($intentResult->paymentReference)->toBeNull()
        ->and($intentResult->paymentStatus)->toBeNull()
        ->and($intentResult->paymentIntentReference)->toBe('pi_intent_failed');
});

it('queues exactly one automatic email when a verified payment succeeds', function () {
    Mail::fake();

    $customer = User::factory()->create(['email' => 'buyer@example.test']);
    $order = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-AUTO-EMAIL-001',
        'customer_email' => 'buyer@example.test',
        'total_amount' => 8200,
        'currency' => 'USD',
    ]);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['gateway']->update(['code' => 'stripe']);
    $records['attempt']->update(['gateway_reference' => 'cs_no_auto_email']);

    $result = new WebhookResult(
        eventId: 'evt_no_auto_email',
        eventType: 'checkout.session.completed',
        paymentReference: 'cs_no_auto_email',
        paymentStatus: PaymentAttemptStatus::Succeeded,
        amountMinor: 8200,
        currency: 'USD',
        metadata: [
            'order_id' => (string) $order->getKey(),
            'payment_id' => (string) $records['payment']->getKey(),
            'payment_attempt_id' => (string) $records['attempt']->getKey(),
        ],
    );

    app(ProcessStripeWebhookService::class)->handle($records['gateway'], $result);

    Mail::assertQueuedOnce(OrderPaidMail::class);
    Mail::assertQueued(OrderPaidMail::class, 'buyer@example.test');
    Mail::assertNothingSent();

    expect($records['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid);
});

it('does not send an in-app success notification while the payment is still processing', function () {
    Notification::fake();

    $customer = User::factory()->create(['email' => 'buyer@example.test']);
    $order = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-PENDING-NO-NOTIFY',
        'customer_email' => 'buyer@example.test',
        'total_amount' => 5100,
        'currency' => 'USD',
    ]);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['gateway']->update(['code' => 'stripe']);
    $records['attempt']->update(['gateway_reference' => 'cs_pending_no_notify']);

    $result = new WebhookResult(
        eventId: 'evt_pending_no_notify',
        eventType: 'checkout.session.async_payment_succeeded',
        paymentReference: 'cs_pending_no_notify',
        paymentStatus: PaymentAttemptStatus::Processing,
        amountMinor: 5100,
        currency: 'USD',
        metadata: [
            'order_id' => (string) $order->getKey(),
            'payment_id' => (string) $records['payment']->getKey(),
            'payment_attempt_id' => (string) $records['attempt']->getKey(),
        ],
    );

    app(ProcessStripeWebhookService::class)->handle($records['gateway'], $result);
    app(PaymentNotificationService::class)->paymentSucceeded((string) $records['payment']->getKey());

    Notification::assertNotSentTo($customer, PaymentSucceededNotification::class);
    expect($order->fresh()->status)->toBe(OrderStatus::Pending);
});

it('does not send duplicate in-app notifications when the same successful webhook is processed more than once', function () {
    Notification::fake();

    $customer = User::factory()->create(['email' => 'buyer@example.test']);
    $order = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-NOTIFY-DUP',
        'customer_email' => 'buyer@example.test',
        'total_amount' => 8200,
        'currency' => 'USD',
    ]);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['gateway']->update(['code' => 'stripe']);
    $records['attempt']->update(['gateway_reference' => 'cs_notify_dup']);

    $result = new WebhookResult(
        eventId: 'evt_notify_dup',
        eventType: 'checkout.session.completed',
        paymentReference: 'cs_notify_dup',
        paymentStatus: PaymentAttemptStatus::Succeeded,
        amountMinor: 8200,
        currency: 'USD',
        metadata: [
            'order_id' => (string) $order->getKey(),
            'payment_id' => (string) $records['payment']->getKey(),
            'payment_attempt_id' => (string) $records['attempt']->getKey(),
        ],
    );

    app(ProcessStripeWebhookService::class)->handle($records['gateway'], $result);
    app(ProcessStripeWebhookService::class)->handle($records['gateway'], $result);

    Notification::assertSentToTimes($customer, PaymentSucceededNotification::class, 1);
    expect($records['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded);
});

it('does not let a notification delivery failure reverse a successful payment', function () {
    app()->bind(NotificationDelivery::class, fn () => new class implements NotificationDelivery
    {
        public function send(User $recipient, BaseNotification $notification): void
        {
            throw new RuntimeException('notification transport unavailable');
        }
    });

    $customer = User::factory()->create(['email' => 'buyer@example.test']);
    $order = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-EMAIL-FAIL',
        'customer_email' => 'buyer@example.test',
        'total_amount' => 8200,
        'currency' => 'USD',
        'status' => OrderStatus::Paid,
        'paid_at' => now(),
    ]);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Succeeded, PaymentAttemptStatus::Succeeded);

    app(PaymentNotificationService::class)->paymentSucceeded((string) $records['payment']->getKey());

    expect($records['payment']->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid);
});
