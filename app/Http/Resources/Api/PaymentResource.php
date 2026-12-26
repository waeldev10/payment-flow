<?php

namespace App\Http\Resources\Api;

use App\Models\Payment;
use App\Models\PaymentAttempt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Payment */
class PaymentResource extends JsonResource
{
    public static function fromAttempt(PaymentAttempt $attempt): self
    {
        $payment = $attempt->payment;
        $payment->setRelation('latestAttempt', $attempt);

        return new self($payment);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $attempt = $this->relationLoaded('latestAttempt') ? $this->getRelation('latestAttempt') : null;

        return [
            'id' => (string) $this->getKey(),
            'payment_number' => $this->payment_number,
            'status' => $this->status->value,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'paid_at' => $this->paid_at?->toISOString(),
            'attempt' => $attempt === null ? null : [
                'number' => $attempt->attempt_number,
                'status' => $attempt->status->value,
                'checkout_url' => $attempt->checkout_url,
                'initiated_at' => $attempt->initiated_at?->toISOString(),
                'completed_at' => $attempt->completed_at?->toISOString(),
            ],
        ];
    }
}
