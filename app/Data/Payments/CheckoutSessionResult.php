<?php

namespace App\Data\Payments;

use App\Enums\PaymentAttemptStatus;

final readonly class CheckoutSessionResult
{
    /**
     * @param  array<string, string>  $metadata
     */
    public function __construct(
        public bool $retrieved,
        public ?PaymentAttemptStatus $status = null,
        public ?string $sessionStatus = null,
        public ?string $checkoutUrl = null,
        public ?string $providerReference = null,
        public ?int $amountMinor = null,
        public ?string $currency = null,
        public array $metadata = [],
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
        public ?string $paymentIntentReference = null,
    ) {}

    /**
     * @return array{
     *     retrieved: bool,
     *     status: string|null,
     *     session_status: string|null,
     *     checkout_url: string|null,
     *     provider_reference: string|null,
     *     amount_minor: int|null,
     *     currency: string|null,
     *     metadata: array<string, string>,
     *     error_code: string|null,
     *     error_message: string|null,
     *     payment_intent_reference: string|null
     * }
     */
    public function toArray(): array
    {
        return [
            'retrieved' => $this->retrieved,
            'status' => $this->status?->value,
            'session_status' => $this->sessionStatus,
            'checkout_url' => $this->checkoutUrl,
            'provider_reference' => $this->providerReference,
            'amount_minor' => $this->amountMinor,
            'currency' => $this->currency,
            'metadata' => $this->metadata,
            'error_code' => $this->errorCode,
            'error_message' => $this->errorMessage,
            'payment_intent_reference' => $this->paymentIntentReference,
        ];
    }
}
