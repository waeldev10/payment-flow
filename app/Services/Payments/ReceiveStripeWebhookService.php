<?php

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway;
use App\Exceptions\InvalidWebhookRequestException;
use App\Exceptions\WebhookConfigurationUnavailableException;
use App\Exceptions\WebhookProcessingFailedException;
use App\Models\PaymentGateway as PaymentGatewayRecord;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReceiveStripeWebhookService
{
    public function __construct(
        private readonly PaymentGateway $paymentGateway,
        private readonly ProcessStripeWebhookService $processor,
    ) {}

    public function handle(string $payload, string $signature): WebhookEvent
    {
        try {
            $headers = ['stripe-signature' => $signature];

            if (! $this->paymentGateway->verifyWebhookSignature($payload, $headers)) {
                throw new InvalidWebhookRequestException;
            }

            $gateway = PaymentGatewayRecord::query()
                ->where('code', $this->paymentGateway->gatewayCode())
                ->first();

            if ($gateway === null) {
                throw new WebhookConfigurationUnavailableException;
            }

            $result = $this->paymentGateway->parseVerifiedWebhook($payload, $headers);

            return $this->processor->handle($gateway, $result);
        } catch (InvalidWebhookRequestException|WebhookConfigurationUnavailableException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Stripe webhook processing failed.', [
                'gateway_code' => $this->paymentGateway->gatewayCode(),
                'exception_type' => $exception::class,
            ]);

            throw new WebhookProcessingFailedException;
        }
    }
}
