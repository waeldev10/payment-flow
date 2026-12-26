<?php

namespace App\Data\Payments;

final readonly class PaymentResult
{
    public function __construct(
        public bool $accepted,
        public bool $uncertain = false,
        public ?string $providerReference = null,
        public ?string $checkoutUrl = null,
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
    ) {}

    /**
     * @return array{
     *     accepted: bool,
     *     uncertain: bool,
     *     provider_reference: string|null,
     *     checkout_url: string|null,
     *     error_code: string|null,
     *     error_message: string|null
     * }
     */
    public function toArray(): array
    {
        return [
            'accepted' => $this->accepted,
            'uncertain' => $this->uncertain,
            'provider_reference' => $this->providerReference,
            'checkout_url' => $this->checkoutUrl,
            'error_code' => $this->errorCode,
            'error_message' => $this->errorMessage,
        ];
    }
}
