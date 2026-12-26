<?php

namespace App\Services\Dashboard\Payments;

use App\Models\WebhookEvent;

class ShowWebhookEventService
{
    /**
     * @return array{event: WebhookEvent, safePayload: array<string, mixed>}
     */
    public function handle(WebhookEvent $event): array
    {
        $event->load([
            'gateway:id,name,code',
            'paymentAttempt:id,payment_id,attempt_number,status,gateway_reference',
            'paymentAttempt.payment:id,order_id,payment_number,amount,currency,status',
            'paymentAttempt.payment.order:id,order_number',
            'refund:id,payment_id,gateway_refund_id,amount,currency,status,created_at,processed_at',
            'refund.payment:id,payment_number,order_id,amount,currency,status',
            'refund.payment.order:id,order_number',
        ]);

        $payload = $event->payload ?? [];
        $safePayload = array_intersect_key($payload, array_flip([
            'payment_reference',
            'refund_reference',
            'payment_status',
            'refund_status',
            'amount_minor',
            'currency',
            'payment_intent_reference',
            'metadata',
        ]));
        if (array_key_exists('metadata', $safePayload)) {
            $metadata = $safePayload['metadata'];

            if (is_array($metadata)) {
                $safePayload['metadata'] = array_intersect_key($metadata, array_flip(['order_id', 'payment_id', 'payment_attempt_id']));

                if ($safePayload['metadata'] === []) {
                    unset($safePayload['metadata']);
                }
            } else {
                unset($safePayload['metadata']);
            }
        }

        return ['event' => $event, 'safePayload' => $safePayload];
    }
}
