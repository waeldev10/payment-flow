<?php

namespace App\Data\Payments;

use App\Enums\RefundStatus;

final readonly class RefundRetrievalResult
{
    /**
     * @param  array<string, string>  $metadata
     */
    public function __construct(
        public bool $retrieved,
        public ?RefundStatus $status = null,
        public ?string $providerStatus = null,
        public ?string $providerReference = null,
        public ?int $amountMinor = null,
        public ?string $currency = null,
        public ?string $paymentIntentReference = null,
        public array $metadata = [],
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
    ) {}

    /**
     * @return array{
     *     retrieved: bool,
     *     status: string|null,
     *     provider_status: string|null,
     *     provider_reference: string|null,
     *     amount_minor: int|null,
     *     currency: string|null,
     *     payment_intent_reference: string|null,
     *     metadata: array<string, string>,
     *     error_code: string|null,
     *     error_message: string|null
     * }
     */
    public function toArray(): array
    {
        return [
            'retrieved' => $this->retrieved,
            'status' => $this->status?->value,
            'provider_status' => $this->providerStatus,
            'provider_reference' => $this->providerReference,
            'amount_minor' => $this->amountMinor,
            'currency' => $this->currency,
            'payment_intent_reference' => $this->paymentIntentReference,
            'metadata' => $this->metadata,
            'error_code' => $this->errorCode,
            'error_message' => $this->errorMessage,
        ];
    }
}
