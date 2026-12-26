<?php

use App\Data\Payments\CheckoutSessionRequest;
use App\Data\Payments\GatewayCapabilities;
use App\Data\Payments\PaymentResult;
use App\Data\Payments\WebhookResult;
use App\Enums\PaymentAttemptStatus;
use App\Models\User;
use App\Notifications\PaymentSucceededNotification;
use App\Services\Notifications\LaravelNotificationDelivery;
use Illuminate\Support\Facades\Notification;

it('represents a checkout request and provider capabilities without provider-specific data', function () {
    $request = new CheckoutSessionRequest(
        amountMinor: 12500,
        currency: 'USD',
        paymentReference: '01J00000000000000000000000',
        idempotencyKey: 'attempt-key-1',
        customerEmail: 'customer@example.test',
        returnUrl: 'https://example.test/return',
        cancelUrl: 'https://example.test/cancel',
        requestedPaymentMethods: ['cards', 'mada'],
        metadata: ['order_number' => 'ORD-1001'],
    );
    $capabilities = new GatewayCapabilities(
        available: true,
        paymentMethods: ['cards', 'mada'],
        currencies: ['USD', 'SAR'],
    );

    expect($request->amountMinor)->toBe(12500)
        ->and($request->currency)->toBe('USD')
        ->and($request->requestedPaymentMethods)->toBe(['cards', 'mada'])
        ->and($capabilities->paymentMethods)->toBe(['cards', 'mada'])
        ->and($capabilities->currencies)->toBe(['USD', 'SAR']);
});

it('exposes only normalized safe payment result fields', function () {
    $result = new PaymentResult(
        accepted: true,
        providerReference: 'provider-ref-1',
        checkoutUrl: 'https://example.test/checkout',
    );
    $uncertainResult = new PaymentResult(
        accepted: false,
        uncertain: true,
        errorCode: 'provider_timeout',
        errorMessage: 'The provider response could not be confirmed.',
    );

    expect($result->toArray())->toBe([
        'accepted' => true,
        'uncertain' => false,
        'provider_reference' => 'provider-ref-1',
        'checkout_url' => 'https://example.test/checkout',
        'error_code' => null,
        'error_message' => null,
    ])->not->toHaveKeys(['secret', 'request', 'response', 'card_number', 'cvv'])
        ->and($uncertainResult->uncertain)->toBeTrue()
        ->and($uncertainResult->errorCode)->toBe('provider_timeout');
});

it('normalizes webhook identifiers and application statuses', function () {
    $result = new WebhookResult(
        eventId: 'event-1',
        eventType: 'payment.completed',
        paymentReference: 'provider-ref-1',
        paymentStatus: PaymentAttemptStatus::Succeeded,
    );

    expect($result->eventId)->toBe('event-1')
        ->and($result->paymentReference)->toBe('provider-ref-1')
        ->and($result->paymentStatus)->toBe(PaymentAttemptStatus::Succeeded)
        ->and($result->refundReference)->toBeNull();
});

it('delivers a multi-channel Laravel notification through the notification delivery contract', function () {
    Notification::fake();
    $user = User::factory()->create();
    $notification = new PaymentSucceededNotification(
        orderId: '01J00000000000000000000000',
        orderNumber: 'ORD-CONTRACT-1',
        paymentNumber: 'PAY-CONTRACT-1',
        amount: 1200,
        currency: 'USD',
    );

    app(LaravelNotificationDelivery::class)->send($user, $notification);

    Notification::assertSentTo($user, PaymentSucceededNotification::class);
    expect($notification->via($user))->toBe(['database', 'mail']);
});
