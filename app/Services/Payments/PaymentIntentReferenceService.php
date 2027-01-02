<?php

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway;
use App\Exceptions\PaymentGatewayConfigurationException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\Refund;
use Illuminate\Support\Facades\Log;
use Throwable;

class PaymentIntentReferenceService
{
    public function __construct(
        private readonly PaymentStateValidator $validator,
    ) {}

    public function remember(PaymentAttempt $attempt, ?string $reference): void
    {
        $reference = is_string($reference) ? trim($reference) : '';

        if ($reference === '') {
            return;
        }

        $responseData = is_array($attempt->response_data) ? $attempt->response_data : [];

        if (($responseData['payment_intent_reference'] ?? null) === $reference) {
            return;
        }

        $responseData['payment_intent_reference'] = $reference;
        $attempt->forceFill(['response_data' => $responseData])->save();
    }

    /**
     * @return array{reference: string|null, error: string|null}
     */
    public function resolveForRefund(
        Refund $refund,
        PaymentAttempt $attempt,
        Payment $payment,
        Order $order,
        PaymentGateway $adapter,
    ): array {
        $stored = $this->storedReference($attempt);

        if ($stored !== '') {
            return ['reference' => $stored, 'error' => null];
        }

        $gatewayReference = is_string($attempt->gateway_reference)
            ? trim($attempt->gateway_reference)
            : '';

        if ($gatewayReference === '') {
            Log::warning('Refund verification skipped because the original provider reference is missing.', [
                'refund_id' => (string) $refund->getKey(),
                'payment_attempt_id' => (string) $attempt->getKey(),
            ]);

            return ['reference' => null, 'error' => __('payments.refund_payment_intent_missing')];
        }

        if (str_starts_with($gatewayReference, 'pi_')) {
            $this->remember($attempt, $gatewayReference);

            return ['reference' => $gatewayReference, 'error' => null];
        }

        try {
            $session = $adapter->retrieveCheckoutSession($gatewayReference);
        } catch (PaymentGatewayConfigurationException) {
            return ['reference' => null, 'error' => __('payments.provider_status_unavailable')];
        } catch (Throwable $exception) {
            Log::error('Refund verification could not retrieve the original checkout session.', [
                'refund_id' => (string) $refund->getKey(),
                'payment_attempt_id' => (string) $attempt->getKey(),
                'exception_type' => $exception::class,
            ]);

            return ['reference' => null, 'error' => __('payments.provider_status_unavailable')];
        }

        if (! $session->retrieved) {
            return [
                'reference' => null,
                'error' => $session->errorMessage ?? __('payments.provider_status_unavailable'),
            ];
        }

        if ($session->providerReference === null
            || $session->providerReference !== $attempt->gateway_reference
            || ! $this->validator->matchesAttempt(
                attempt: $attempt,
                payment: $payment,
                order: $order,
                amountMinor: $session->amountMinor,
                currency: $session->currency,
                metadata: $session->metadata,
                providerReference: $session->providerReference,
                requireCompleteMetadata: true,
            )) {
            Log::warning('Retrieved checkout session did not match local payment records while resolving refund intent.', [
                'refund_id' => (string) $refund->getKey(),
                'payment_attempt_id' => (string) $attempt->getKey(),
            ]);

            return ['reference' => null, 'error' => __('payments.refund_status_unverifiable')];
        }

        $resolved = is_string($session->paymentIntentReference)
            ? trim($session->paymentIntentReference)
            : '';

        if ($resolved === '') {
            Log::warning('Refund verification skipped because the checkout session has no payment intent.', [
                'refund_id' => (string) $refund->getKey(),
                'payment_attempt_id' => (string) $attempt->getKey(),
            ]);

            return ['reference' => null, 'error' => __('payments.refund_payment_intent_missing')];
        }

        $this->remember($attempt, $resolved);

        return ['reference' => $resolved, 'error' => null];
    }

    private function storedReference(PaymentAttempt $attempt): string
    {
        $responseData = is_array($attempt->response_data) ? $attempt->response_data : [];

        return is_string($responseData['payment_intent_reference'] ?? null)
            ? trim($responseData['payment_intent_reference'])
            : '';
    }
}
