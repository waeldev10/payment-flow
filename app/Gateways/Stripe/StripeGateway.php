<?php

namespace App\Gateways\Stripe;

use App\Contracts\Payments\PaymentGateway as PaymentGatewayContract;
use App\Data\Payments\CheckoutSessionRequest;
use App\Data\Payments\CheckoutSessionResult;
use App\Data\Payments\GatewayCapabilities;
use App\Data\Payments\PaymentResult;
use App\Data\Payments\RefundRequest;
use App\Data\Payments\RefundResult;
use App\Data\Payments\RefundRetrievalResult;
use App\Data\Payments\WebhookResult;
use App\Enums\PaymentAttemptStatus;
use App\Enums\RefundStatus;
use App\Exceptions\InvalidWebhookRequestException;
use App\Exceptions\PaymentGatewayConfigurationException;
use App\Exceptions\WebhookConfigurationUnavailableException;
use Illuminate\Support\Facades\Log;
use Stripe\Checkout\Session;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Exception\UnexpectedValueException;
use Stripe\PaymentIntent;
use Stripe\Refund;
use Stripe\StripeClient;
use Stripe\Webhook;
use Throwable;

class StripeGateway implements PaymentGatewayContract
{
    public function gatewayCode(): string
    {
        return 'stripe';
    }

    public function capabilities(): GatewayCapabilities
    {
        $issues = [];
        $secret = config('services.stripe.secret');

        if (config('services.stripe.mode') !== 'sandbox') {
            $issues[] = 'sandbox_mode_required';
        }

        if (! $this->isTestSecretKey($secret)) {
            $issues[] = is_string($secret) && $secret !== '' ? 'test_secret_required' : 'secret_missing';
        }

        $webhookSecret = config('services.stripe.webhook_secret');

        if (! is_string($webhookSecret) || ! str_starts_with($webhookSecret, 'whsec_')) {
            $issues[] = 'webhook_secret_missing';
        }

        return new GatewayCapabilities(
            available: $issues === [],
            paymentMethods: ['cards'],
            currencies: config('payment.supported_currencies', []),
            configurationIssues: $issues,
        );
    }

    public function createCheckoutSession(CheckoutSessionRequest $request): PaymentResult
    {
        if (! $this->hasSandboxCredentials()) {
            throw new PaymentGatewayConfigurationException(__('payments.gateway_not_configured'));
        }

        try {
            $session = $this->client()->checkout->sessions->create([
                'mode' => 'payment',
                'line_items' => [[
                    'price_data' => [
                        'currency' => mb_strtolower($request->currency),
                        'product_data' => [
                            'name' => $request->paymentReference,
                        ],
                        'unit_amount' => $request->amountMinor,
                    ],
                    'quantity' => 1,
                ]],
                'customer_email' => $request->customerEmail,
                'client_reference_id' => $request->paymentReference,
                'success_url' => $request->returnUrl,
                'cancel_url' => $request->cancelUrl,
                'metadata' => $request->metadata,
                'payment_intent_data' => [
                    'metadata' => $request->metadata,
                ],
            ], [
                'idempotency_key' => $request->idempotencyKey,
            ]);
        } catch (ApiConnectionException) {
            return new PaymentResult(
                accepted: false,
                uncertain: true,
                errorCode: 'provider_timeout',
                errorMessage: __('payments.provider_outcome_uncertain'),
            );
        } catch (ApiErrorException $exception) {
            $uncertain = $exception->getHttpStatus() >= 500;

            return new PaymentResult(
                accepted: false,
                uncertain: $uncertain,
                errorCode: $uncertain ? 'provider_unavailable' : 'provider_rejected',
                errorMessage: $uncertain
                    ? __('payments.provider_outcome_uncertain')
                    : __('payments.provider_rejected'),
            );
        } catch (Throwable $exception) {
            Log::error('Stripe checkout session request failed unexpectedly.', [
                'exception_type' => $exception::class,
            ]);

            return new PaymentResult(
                accepted: false,
                uncertain: true,
                errorCode: 'provider_unavailable',
                errorMessage: __('payments.provider_outcome_uncertain'),
            );
        }

        if (! is_string($session->id) || ! is_string($session->url)) {
            return new PaymentResult(
                accepted: false,
                uncertain: true,
                errorCode: 'invalid_provider_response',
                errorMessage: __('payments.provider_outcome_uncertain'),
            );
        }

        return new PaymentResult(
            accepted: true,
            providerReference: $session->id,
            checkoutUrl: $session->url,
        );
    }

    public function retrieveCheckoutSession(string $providerReference): CheckoutSessionResult
    {
        if (! $this->hasRetrievalCredentials()) {
            throw new PaymentGatewayConfigurationException(__('payments.gateway_not_configured'));
        }

        if (trim($providerReference) === '') {
            return new CheckoutSessionResult(
                retrieved: false,
                errorCode: 'invalid_provider_reference',
                errorMessage: __('payments.provider_status_unavailable'),
            );
        }

        try {
            $session = $this->client()->checkout->sessions->retrieve($providerReference, []);
        } catch (ApiConnectionException) {
            return new CheckoutSessionResult(
                retrieved: false,
                errorCode: 'provider_timeout',
                errorMessage: __('payments.provider_status_unavailable'),
            );
        } catch (ApiErrorException $exception) {
            Log::warning('Stripe checkout session retrieval failed.', [
                'http_status' => $exception->getHttpStatus(),
                'provider_reference' => $providerReference,
            ]);

            return new CheckoutSessionResult(
                retrieved: false,
                errorCode: 'provider_unavailable',
                errorMessage: __('payments.provider_status_unavailable'),
            );
        } catch (Throwable $exception) {
            Log::error('Stripe checkout session retrieval failed unexpectedly.', [
                'exception_type' => $exception::class,
                'provider_reference' => $providerReference,
            ]);

            return new CheckoutSessionResult(
                retrieved: false,
                errorCode: 'provider_unavailable',
                errorMessage: __('payments.provider_status_unavailable'),
            );
        }

        $data = $session->toArray();
        $sessionStatus = is_string($data['status'] ?? null) ? $data['status'] : null;
        $paymentStatus = is_string($data['payment_status'] ?? null) ? $data['payment_status'] : null;

        $status = match (true) {
            $sessionStatus === 'expired' => PaymentAttemptStatus::Expired,
            $sessionStatus === 'complete' && $paymentStatus === 'paid' => PaymentAttemptStatus::Succeeded,
            in_array($sessionStatus, ['open', 'complete'], true) => PaymentAttemptStatus::Processing,
            default => null,
        };

        if ($status === null) {
            return new CheckoutSessionResult(
                retrieved: false,
                errorCode: 'invalid_provider_response',
                errorMessage: __('payments.provider_status_unavailable'),
            );
        }

        $amountMinor = $data['amount_total'] ?? null;
        $currency = $data['currency'] ?? null;

        return new CheckoutSessionResult(
            retrieved: true,
            status: $status,
            sessionStatus: $sessionStatus,
            checkoutUrl: is_string($data['url'] ?? null) ? $data['url'] : null,
            providerReference: is_string($data['id'] ?? null) ? $data['id'] : null,
            amountMinor: is_int($amountMinor) ? $amountMinor : null,
            currency: is_string($currency) ? mb_strtoupper($currency) : null,
            metadata: $this->safeMetadata($data['metadata'] ?? []),
            paymentIntentReference: $this->referenceId($data['payment_intent'] ?? null),
        );
    }

    public function createRefund(RefundRequest $request): RefundResult
    {
        if (! $this->hasRetrievalCredentials()) {
            throw new PaymentGatewayConfigurationException(__('payments.gateway_not_configured'));
        }

        $paymentIntentReference = is_string($request->paymentIntentReference)
            ? trim($request->paymentIntentReference)
            : '';

        if ($paymentIntentReference === '' && trim($request->providerReference) === '') {
            return new RefundResult(
                accepted: false,
                errorCode: 'invalid_provider_reference',
                errorMessage: __('payments.refund_provider_reference_unavailable'),
            );
        }

        $client = $this->client();

        if ($paymentIntentReference === '') {
            try {
                $session = $client->checkout->sessions->retrieve($request->providerReference, []);
            } catch (ApiConnectionException) {
                return new RefundResult(
                    accepted: false,
                    uncertain: true,
                    errorCode: 'provider_timeout',
                    errorMessage: __('payments.provider_outcome_uncertain'),
                );
            } catch (ApiErrorException $exception) {
                $uncertain = $exception->getHttpStatus() >= 500;

                return new RefundResult(
                    accepted: false,
                    uncertain: $uncertain,
                    errorCode: $uncertain ? 'provider_unavailable' : 'provider_rejected',
                    errorMessage: $uncertain
                        ? __('payments.provider_outcome_uncertain')
                        : __('payments.refund_provider_reference_unavailable'),
                );
            } catch (Throwable $exception) {
                Log::error('Stripe checkout session retrieval for refund failed unexpectedly.', [
                    'exception_type' => $exception::class,
                ]);

                return new RefundResult(
                    accepted: false,
                    uncertain: true,
                    errorCode: 'provider_unavailable',
                    errorMessage: __('payments.provider_outcome_uncertain'),
                );
            }

            $paymentIntentReference = $this->referenceId($session->toArray()['payment_intent'] ?? null) ?? '';

            if ($paymentIntentReference === '') {
                return new RefundResult(
                    accepted: false,
                    errorCode: 'invalid_provider_reference',
                    errorMessage: __('payments.refund_provider_reference_unavailable'),
                );
            }
        }

        try {
            $refund = $client->refunds->create([
                'payment_intent' => $paymentIntentReference,
                'amount' => $request->amountMinor,
                'metadata' => $request->metadata,
            ], [
                'idempotency_key' => $request->idempotencyKey,
            ]);
        } catch (ApiConnectionException) {
            return new RefundResult(
                accepted: false,
                uncertain: true,
                errorCode: 'provider_timeout',
                errorMessage: __('payments.provider_outcome_uncertain'),
            );
        } catch (ApiErrorException $exception) {
            $uncertain = $exception->getHttpStatus() >= 500;

            return new RefundResult(
                accepted: false,
                uncertain: $uncertain,
                errorCode: $uncertain ? 'provider_unavailable' : 'provider_rejected',
                errorMessage: $uncertain
                    ? __('payments.provider_outcome_uncertain')
                    : __('payments.provider_rejected'),
            );
        } catch (Throwable $exception) {
            Log::error('Stripe refund request failed unexpectedly.', [
                'exception_type' => $exception::class,
            ]);

            return new RefundResult(
                accepted: false,
                uncertain: true,
                errorCode: 'provider_unavailable',
                errorMessage: __('payments.provider_outcome_uncertain'),
            );
        }

        $refundData = $refund->toArray();
        $refundId = is_string($refundData['id'] ?? null) ? $refundData['id'] : null;

        if ($refundId === null || $refundId === '') {
            return new RefundResult(
                accepted: false,
                uncertain: true,
                errorCode: 'invalid_provider_response',
                errorMessage: __('payments.provider_outcome_uncertain'),
            );
        }

        if (in_array($refundData['status'] ?? null, ['failed', 'canceled', 'cancelled'], true)) {
            return new RefundResult(
                accepted: false,
                providerReference: $refundId,
                errorCode: 'provider_rejected',
                errorMessage: __('payments.provider_rejected'),
            );
        }

        return new RefundResult(
            accepted: true,
            providerReference: $refundId,
        );
    }

    public function retrieveRefund(string $providerReference): RefundRetrievalResult
    {
        if (! $this->hasRetrievalCredentials()) {
            throw new PaymentGatewayConfigurationException(__('payments.gateway_not_configured'));
        }

        if (trim($providerReference) === '') {
            return new RefundRetrievalResult(
                retrieved: false,
                errorCode: 'invalid_provider_reference',
                errorMessage: __('payments.refund_provider_reference_unavailable'),
            );
        }

        try {
            $refund = $this->client()->refunds->retrieve($providerReference, []);
        } catch (ApiConnectionException) {
            return new RefundRetrievalResult(
                retrieved: false,
                errorCode: 'provider_timeout',
                errorMessage: __('payments.provider_status_unavailable'),
            );
        } catch (ApiErrorException $exception) {
            Log::warning('Stripe refund retrieval failed.', [
                'http_status' => $exception->getHttpStatus(),
                'provider_reference' => $providerReference,
            ]);

            return new RefundRetrievalResult(
                retrieved: false,
                errorCode: 'provider_unavailable',
                errorMessage: __('payments.provider_status_unavailable'),
            );
        } catch (Throwable $exception) {
            Log::error('Stripe refund retrieval failed unexpectedly.', [
                'exception_type' => $exception::class,
                'provider_reference' => $providerReference,
            ]);

            return new RefundRetrievalResult(
                retrieved: false,
                errorCode: 'provider_unavailable',
                errorMessage: __('payments.provider_status_unavailable'),
            );
        }

        $data = $refund->toArray();
        $providerStatus = is_string($data['status'] ?? null) ? $data['status'] : null;
        $amountMinor = $data['amount'] ?? null;
        $currency = $data['currency'] ?? null;

        return new RefundRetrievalResult(
            retrieved: true,
            status: $this->refundStatus('', $data),
            providerStatus: $providerStatus,
            providerReference: is_string($data['id'] ?? null) ? $data['id'] : null,
            amountMinor: is_int($amountMinor) ? $amountMinor : null,
            currency: is_string($currency) ? mb_strtoupper($currency) : null,
            paymentIntentReference: $this->referenceId($data['payment_intent'] ?? null),
            metadata: $this->safeMetadata($data['metadata'] ?? []),
        );
    }

    /**
     * @param  array<string, string|array<int, string>>  $headers
     */
    public function verifyWebhookSignature(string $payload, array $headers): bool
    {
        $signature = $headers['stripe-signature'] ?? $headers['Stripe-Signature'] ?? null;
        $secret = config('services.stripe.webhook_secret');

        if (! is_string($secret) || $secret === '' || ! str_starts_with($secret, 'whsec_')) {
            throw new WebhookConfigurationUnavailableException;
        }

        if (! is_string($signature) || $signature === '') {
            return false;
        }

        try {
            Webhook::constructEvent($payload, $signature, $secret);
        } catch (SignatureVerificationException|UnexpectedValueException) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, string|array<int, string>>  $headers
     */
    public function parseVerifiedWebhook(string $payload, array $headers): WebhookResult
    {
        $signature = $headers['stripe-signature'] ?? $headers['Stripe-Signature'] ?? null;
        $secret = config('services.stripe.webhook_secret');

        if (! is_string($secret) || $secret === '' || ! str_starts_with($secret, 'whsec_')) {
            throw new WebhookConfigurationUnavailableException;
        }

        if (! is_string($signature) || $signature === '') {
            throw new InvalidWebhookRequestException;
        }

        try {
            $event = Webhook::constructEvent($payload, $signature, $secret);
        } catch (SignatureVerificationException|UnexpectedValueException) {
            throw new InvalidWebhookRequestException;
        }

        if (($event->toArray()['livemode'] ?? false) === true) {
            throw new PaymentGatewayConfigurationException(__('payments.invalid_webhook'));
        }

        $object = $event->data->object;

        if ($object instanceof Refund) {
            $refundData = $object->toArray();

            return new WebhookResult(
                eventId: (string) $event->id,
                eventType: (string) $event->type,
                refundReference: is_string($refundData['id'] ?? null) ? $refundData['id'] : null,
                refundStatus: $this->refundStatus((string) $event->type, $refundData),
                amountMinor: is_int($refundData['amount'] ?? null) ? $refundData['amount'] : null,
                currency: is_string($refundData['currency'] ?? null) ? mb_strtoupper($refundData['currency']) : null,
                paymentIntentReference: $this->referenceId($refundData['payment_intent'] ?? null),
                metadata: $this->safeMetadata($refundData['metadata'] ?? []),
            );
        }

        $sessionData = $object instanceof Session ? $object->toArray() : [];
        $paymentIntentData = $object instanceof PaymentIntent ? $object->toArray() : [];
        $metadata = $this->safeMetadata($sessionData['metadata'] ?? $paymentIntentData['metadata'] ?? []);
        $paymentIntent = $sessionData['payment_intent'] ?? null;
        $paymentIntentReference = is_string($paymentIntent)
            ? $paymentIntent
            : (is_array($paymentIntent) && is_string($paymentIntent['id'] ?? null)
                ? $paymentIntent['id']
                : (is_string($paymentIntentData['id'] ?? null) ? $paymentIntentData['id'] : null));
        $amountMinor = $sessionData['amount_total'] ?? $paymentIntentData['amount'] ?? null;
        $currency = $sessionData['currency'] ?? $paymentIntentData['currency'] ?? null;

        return new WebhookResult(
            eventId: (string) $event->id,
            eventType: (string) $event->type,
            paymentReference: is_string($sessionData['id'] ?? null) ? $sessionData['id'] : null,
            paymentStatus: $this->paymentStatus((string) $event->type, $sessionData),
            amountMinor: is_int($amountMinor) ? $amountMinor : null,
            currency: is_string($currency) ? mb_strtoupper($currency) : null,
            paymentIntentReference: $paymentIntentReference,
            metadata: $metadata,
        );
    }

    private function client(): StripeClient
    {
        $secret = config('services.stripe.secret');

        if (! $this->isTestSecretKey($secret)) {
            throw new PaymentGatewayConfigurationException(__('payments.gateway_not_configured'));
        }

        return new StripeClient([
            'api_key' => $secret,
            'max_network_retries' => 0,
        ]);
    }

    private function isTestSecretKey(mixed $secret): bool
    {
        return is_string($secret)
            && (str_starts_with($secret, 'sk_test_') || str_starts_with($secret, 'rk_test_'));
    }

    private function hasSandboxCredentials(): bool
    {
        return $this->capabilities()->available;
    }

    private function hasRetrievalCredentials(): bool
    {
        return config('services.stripe.mode') === 'sandbox'
            && $this->isTestSecretKey(config('services.stripe.secret'));
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function paymentStatus(string $eventType, array $session): ?PaymentAttemptStatus
    {
        return match ($eventType) {
            'checkout.session.completed' => ($session['payment_status'] ?? null) === 'paid'
                ? PaymentAttemptStatus::Succeeded
                : PaymentAttemptStatus::Processing,
            'checkout.session.async_payment_succeeded' => ($session['payment_status'] ?? null) === 'paid'
                ? PaymentAttemptStatus::Succeeded
                : PaymentAttemptStatus::Processing,
            'checkout.session.async_payment_failed' => PaymentAttemptStatus::Failed,
            'checkout.session.expired' => PaymentAttemptStatus::Expired,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $refund
     */
    private function refundStatus(string $eventType, array $refund): ?RefundStatus
    {
        if ($eventType === 'refund.failed') {
            return RefundStatus::Failed;
        }

        return match ($refund['status'] ?? null) {
            'pending', 'requires_action' => RefundStatus::Processing,
            'succeeded' => RefundStatus::Succeeded,
            'failed' => RefundStatus::Failed,
            'canceled', 'cancelled' => RefundStatus::Cancelled,
            default => null,
        };
    }

    private function referenceId(mixed $reference): ?string
    {
        if (is_string($reference) && trim($reference) !== '') {
            return $reference;
        }

        if (is_array($reference) && is_string($reference['id'] ?? null) && trim($reference['id']) !== '') {
            return $reference['id'];
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private function safeMetadata(mixed $metadata): array
    {
        if (! is_array($metadata)) {
            return [];
        }

        $safe = [];

        foreach (['payment_id', 'payment_attempt_id', 'order_id', 'refund_id'] as $key) {
            $value = $metadata[$key] ?? null;

            if (is_string($value) && mb_strlen($value) <= 64) {
                $safe[$key] = $value;
            }
        }

        return $safe;
    }
}
