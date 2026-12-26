<?php

namespace App\Services\Payments;

use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\PaymentGatewayConfigurationException;
use App\Exceptions\PaymentInitiationException;
use App\Models\PaymentAttempt;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

class StartStorefrontPaymentService
{
    public function __construct(private readonly InitiatePaymentService $payments) {}

    public function handle(string $orderId, User $customer): RedirectResponse
    {
        try {
            $attempt = $this->payments->handle($orderId, $customer);
        } catch (PaymentGatewayConfigurationException|PaymentInitiationException $exception) {
            return redirect()->route('orders.show', $orderId)->with('payment_error', $exception->getMessage());
        }

        return $this->responseFor($orderId, $attempt);
    }

    private function responseFor(string $orderId, PaymentAttempt $attempt): RedirectResponse
    {
        $attempt->loadMissing('payment');

        if ($attempt->status === PaymentAttemptStatus::Succeeded
            || $attempt->payment?->status === PaymentStatus::Succeeded) {
            return redirect()->route('orders.show', $orderId)->with('payment_outcome', 'succeeded');
        }

        if (is_string($attempt->checkout_url) && $attempt->checkout_url !== '') {
            return redirect()->away($attempt->checkout_url);
        }

        return redirect()->route('orders.show', $orderId)->with('payment_pending', true);
    }
}
