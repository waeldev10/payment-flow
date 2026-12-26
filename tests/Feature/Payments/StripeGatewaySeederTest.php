<?php

use App\Exceptions\PaymentGatewayConfigurationException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\Payments\InitiatePaymentService;
use Database\Seeders\StripeGatewaySeeder;
use Tests\Support\OrderTestHelpers;

it('creates Stripe active only when sandbox credentials and webhook configuration are present', function () {
    config([
        'services.stripe.mode' => 'sandbox',
        'services.stripe.secret' => 'sk_test_seed_placeholder',
        'services.stripe.webhook_secret' => 'whsec_seed_placeholder',
    ]);

    $this->seed(StripeGatewaySeeder::class);

    expect(PaymentGateway::query()->where('code', 'stripe')->sole()->is_active)->toBeTrue();
});

it('creates Stripe inactive when required sandbox credentials are missing', function () {
    config([
        'services.stripe.mode' => 'sandbox',
        'services.stripe.secret' => null,
        'services.stripe.webhook_secret' => null,
    ]);

    $this->seed(StripeGatewaySeeder::class);

    expect(PaymentGateway::query()->where('code', 'stripe')->sole()->is_active)->toBeFalse();
});

it('preserves administrator deactivation when the Stripe seeder is run again', function () {
    config([
        'services.stripe.mode' => 'sandbox',
        'services.stripe.secret' => 'sk_test_seed_placeholder',
        'services.stripe.webhook_secret' => 'whsec_seed_placeholder',
    ]);
    $this->seed(StripeGatewaySeeder::class);
    $gateway = PaymentGateway::query()->where('code', 'stripe')->sole();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'admin')
        ->patch(route('dashboard.gateways.toggle', $gateway), ['active' => false])
        ->assertSessionHas('success');

    $this->seed(StripeGatewaySeeder::class);

    expect(PaymentGateway::query()->where('code', 'stripe')->sole()->is_active)->toBeFalse();
});

it('does not create a new payment when the configured gateway is disabled', function () {
    config([
        'services.stripe.mode' => 'sandbox',
        'services.stripe.secret' => 'sk_test_disabled_placeholder',
        'services.stripe.webhook_secret' => 'whsec_disabled_placeholder',
    ]);
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create();
    OrderTestHelpers::createOrderItem($order);
    PaymentGateway::query()->create([
        'code' => 'stripe',
        'name' => 'Stripe',
        'is_active' => false,
        'supported_currencies' => ['USD', 'SAR', 'YER'],
        'settings' => null,
    ]);

    expect(fn () => app(InitiatePaymentService::class)->handle((string) $order->getKey(), $customer))
        ->toThrow(PaymentGatewayConfigurationException::class);
    expect(Payment::query()->count())->toBe(0);
});
