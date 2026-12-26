<?php

namespace Tests\Support;

use App\Contracts\Payments\PaymentGateway;
use App\Data\Payments\CheckoutSessionRequest;
use App\Data\Payments\CheckoutSessionResult;
use App\Data\Payments\GatewayCapabilities;
use App\Data\Payments\PaymentResult;
use App\Data\Payments\WebhookResult;
use Closure;
use RuntimeException;

class FakePaymentGateway implements PaymentGateway
{
    public ?Closure $createCheckoutSessionHandler = null;

    public ?Closure $retrieveCheckoutSessionHandler = null;

    public ?Closure $capabilitiesHandler = null;

    public function __construct(
        private readonly string $gatewayCode = 'stripe',
    ) {}

    public function gatewayCode(): string
    {
        return $this->gatewayCode;
    }

    public function capabilities(): GatewayCapabilities
    {
        if ($this->capabilitiesHandler !== null) {
            return ($this->capabilitiesHandler)();
        }

        return new GatewayCapabilities(true, ['cards'], ['USD', 'SAR', 'YER']);
    }

    public function createCheckoutSession(CheckoutSessionRequest $request): PaymentResult
    {
        if ($this->createCheckoutSessionHandler === null) {
            throw new RuntimeException('No create checkout session handler configured.');
        }

        return ($this->createCheckoutSessionHandler)($request);
    }

    public function retrieveCheckoutSession(string $providerReference): CheckoutSessionResult
    {
        if ($this->retrieveCheckoutSessionHandler === null) {
            throw new RuntimeException('No retrieve checkout session handler configured.');
        }

        return ($this->retrieveCheckoutSessionHandler)($providerReference);
    }

    public function verifyWebhookSignature(string $payload, array $headers): bool
    {
        return false;
    }

    public function parseVerifiedWebhook(string $payload, array $headers): WebhookResult
    {
        throw new RuntimeException('Not used in this test.');
    }
}
