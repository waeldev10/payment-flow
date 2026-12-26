<?php

namespace Database\Seeders;

use App\Models\PaymentGateway;
use Illuminate\Database\Seeder;

class StripeGatewaySeeder extends Seeder
{
    public function run(): void
    {
        $secret = config('services.stripe.secret');
        $webhookSecret = config('services.stripe.webhook_secret');
        $isTestSecretKey = is_string($secret)
            && (str_starts_with($secret, 'sk_test_') || str_starts_with($secret, 'rk_test_'));
        $isConfiguredForSandbox = config('services.stripe.mode') === 'sandbox'
            && $isTestSecretKey
            && is_string($webhookSecret)
            && str_starts_with($webhookSecret, 'whsec_');

        PaymentGateway::query()->firstOrCreate(
            ['code' => 'stripe'],
            [
                'name' => 'Stripe',
                'is_active' => $isConfiguredForSandbox,
                'supported_currencies' => config('payment.supported_currencies', []),
                'settings' => null,
            ],
        );
    }
}
