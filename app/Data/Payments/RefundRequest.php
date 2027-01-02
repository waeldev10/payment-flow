<?php

namespace App\Data\Payments;

final readonly class RefundRequest
{
    /**
     * @param  array<string, string>  $metadata
     */
    public function __construct(
        public string $providerReference,
        public int $amountMinor,
        public string $currency,
        public string $idempotencyKey,
        public array $metadata = [],
        public ?string $paymentIntentReference = null,
    ) {}

    /**
     * @return array{
     *     provider_reference: string,
     *     amount_minor: int,
     *     currency: string,
     *     idempotency_key: string,
     *     metadata: array<string, string>,
     *     payment_intent_reference: string|null
     * }
     */
    public function toArray(): array
    {
        return [
            'provider_reference' => $this->providerReference,
            'amount_minor' => $this->amountMinor,
            'currency' => $this->currency,
            'idempotency_key' => $this->idempotencyKey,
            'metadata' => $this->metadata,
            'payment_intent_reference' => $this->paymentIntentReference,
        ];
    }
}
