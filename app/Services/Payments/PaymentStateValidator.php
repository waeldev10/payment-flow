<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;

class PaymentStateValidator
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function matchesAttempt(
        PaymentAttempt $attempt,
        Payment $payment,
        Order $order,
        ?int $amountMinor,
        ?string $currency,
        array $metadata,
        ?string $providerReference = null,
        bool $requireCompleteMetadata = false,
    ): bool {
        if ($amountMinor !== $payment->amount || $currency !== $payment->currency) {
            return false;
        }

        if (! $this->metadataMatches($attempt, $payment, $order, $metadata, $requireCompleteMetadata)) {
            return false;
        }

        if ($attempt->gateway_reference !== null
            && $providerReference !== null
            && $attempt->gateway_reference !== $providerReference) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function metadataMatches(
        PaymentAttempt $attempt,
        Payment $payment,
        Order $order,
        array $metadata,
        bool $requireCompleteMetadata,
    ): bool {
        $expectedMetadata = [
            'payment_attempt_id' => (string) $attempt->getKey(),
            'payment_id' => (string) $payment->getKey(),
            'order_id' => (string) $order->getKey(),
        ];

        foreach ($expectedMetadata as $key => $expected) {
            $value = $metadata[$key] ?? null;

            if ($value !== null && $value !== $expected) {
                return false;
            }

            if ($value === null && $requireCompleteMetadata) {
                return false;
            }
        }

        return true;
    }
}
