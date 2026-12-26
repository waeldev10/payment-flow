<?php

namespace App\Contracts\Payments;

use App\Data\Payments\CheckoutSessionRequest;
use App\Data\Payments\CheckoutSessionResult;
use App\Data\Payments\GatewayCapabilities;
use App\Data\Payments\PaymentResult;
use App\Data\Payments\WebhookResult;

interface PaymentGateway
{
    public function gatewayCode(): string;

    public function capabilities(): GatewayCapabilities;

    public function createCheckoutSession(CheckoutSessionRequest $request): PaymentResult;

    public function retrieveCheckoutSession(string $providerReference): CheckoutSessionResult;

    /**
     * @param  array<string, string|array<int, string>>  $headers
     */
    public function verifyWebhookSignature(string $payload, array $headers): bool;

    /**
     * @param  array<string, string|array<int, string>>  $headers
     */
    public function parseVerifiedWebhook(string $payload, array $headers): WebhookResult;
}
