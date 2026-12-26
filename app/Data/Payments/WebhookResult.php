<?php

namespace App\Data\Payments;

use App\Enums\PaymentAttemptStatus;
use App\Enums\RefundStatus;

final readonly class WebhookResult
{
    public function __construct(
        public string $eventId,
        public string $eventType,
        public ?string $paymentReference = null,
        public ?string $refundReference = null,
        public ?PaymentAttemptStatus $paymentStatus = null,
        public ?RefundStatus $refundStatus = null,
        public ?int $amountMinor = null,
        public ?string $currency = null,
        public ?string $paymentIntentReference = null,
        public array $metadata = [],
    ) {}

    /**
     * @return array{
     *     payment_reference: string|null,
     *     refund_reference: string|null,
     *     payment_status: string|null,
     *     refund_status: string|null,
     *     amount_minor: int|null,
     *     currency: string|null,
     *     payment_intent_reference: string|null,
     *     metadata: array<string, string>
     * }
     */
    public function toArray(): array
    {
        return [
            'payment_reference' => $this->paymentReference,
            'refund_reference' => $this->refundReference,
            'payment_status' => $this->paymentStatus?->value,
            'refund_status' => $this->refundStatus?->value,
            'amount_minor' => $this->amountMinor,
            'currency' => $this->currency,
            'payment_intent_reference' => $this->paymentIntentReference,
            'metadata' => $this->metadata,
        ];
    }
}
