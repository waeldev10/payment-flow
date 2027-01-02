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

it('returns a client error for a malformed or unsigned webhook request', function () {
    config(['services.stripe.webhook_secret' => 'whsec_request_placeholder']);

    $this->call('POST', route('webhooks.stripe'), [], [], [], ['CONTENT_TYPE' => 'application/json'], '{')
        ->assertBadRequest();
});

it('returns a server availability error when webhook signing configuration is missing', function () {
    config(['services.stripe.webhook_secret' => null]);

    $this->postJson(route('webhooks.stripe'), ['id' => 'evt_test_missing_config'])
        ->assertServiceUnavailable()
        ->assertJsonPath('message', __('payments.webhook_temporarily_unavailable'));
});

it('returns a generic server error and hides internal details when webhook handling fails', function () {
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
            throw new RuntimeException('not used');
        }

        public function retrieveCheckoutSession(string $providerReference): CheckoutSessionResult
        {
            throw new RuntimeException('not used');
        }

        public function createRefund(RefundRequest $request): RefundResult
        {
            throw new RuntimeException('not used');
        }

        public function retrieveRefund(string $providerReference): RefundRetrievalResult
        {
            throw new RuntimeException('not used');
        }

        public function verifyWebhookSignature(string $payload, array $headers): bool
        {
            throw new RuntimeException('private signing implementation detail');
        }

        public function parseVerifiedWebhook(string $payload, array $headers): WebhookResult
        {
            throw new RuntimeException('not used');
        }
    };
    app()->instance(PaymentGateway::class, $gateway);

    $this->postJson(route('webhooks.stripe'), ['id' => 'evt_test_internal_error'])
        ->assertInternalServerError()
        ->assertJsonPath('message', __('payments.webhook_temporarily_unavailable'))
        ->assertDontSee('private signing implementation detail');
});
