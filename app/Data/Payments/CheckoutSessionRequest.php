<?php

namespace App\Data\Payments;

final readonly class CheckoutSessionRequest
{
    /**
     * @param  list<string>  $requestedPaymentMethods
     * @param  array<string, string>  $metadata
     */
    public function __construct(
        public int $amountMinor,
        public string $currency,
        public string $paymentReference,
        public string $idempotencyKey,
        public string $customerEmail,
        public string $returnUrl,
        public string $cancelUrl,
        public array $requestedPaymentMethods = [],
        public array $metadata = [],
    ) {}
}
