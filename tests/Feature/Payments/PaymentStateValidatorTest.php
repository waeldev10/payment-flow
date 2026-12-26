<?php

use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\User;
use App\Services\Payments\PaymentStateValidator;
use Tests\Support\OrderTestHelpers;

it('validates shared payment evidence against the stored attempt and payment', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['total_amount' => 6400, 'currency' => 'USD']);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $attempt = $records['attempt'];
    $attempt->update(['gateway_reference' => 'cs_shared_validator']);
    $payment = $records['payment'];
    $validator = app(PaymentStateValidator::class);
    $metadata = [
        'order_id' => (string) $order->getKey(),
        'payment_id' => (string) $payment->getKey(),
        'payment_attempt_id' => (string) $attempt->getKey(),
    ];

    expect($validator->matchesAttempt(
        attempt: $attempt,
        payment: $payment,
        order: $order,
        amountMinor: 6400,
        currency: 'USD',
        metadata: $metadata,
        providerReference: 'cs_shared_validator',
        requireCompleteMetadata: true,
    ))->toBeTrue()
        ->and($validator->matchesAttempt(
            attempt: $attempt,
            payment: $payment,
            order: $order,
            amountMinor: 6400,
            currency: 'USD',
            metadata: [],
            providerReference: 'cs_shared_validator',
        ))->toBeTrue()
        ->and($validator->matchesAttempt(
            attempt: $attempt,
            payment: $payment,
            order: $order,
            amountMinor: 6400,
            currency: 'USD',
            metadata: [],
            providerReference: 'cs_shared_validator',
            requireCompleteMetadata: true,
        ))->toBeFalse()
        ->and($validator->matchesAttempt(
            attempt: $attempt,
            payment: $payment,
            order: $order,
            amountMinor: 6400,
            currency: 'USD',
            metadata: $metadata,
            providerReference: 'cs_other_reference',
        ))->toBeFalse()
        ->and($validator->matchesAttempt(
            attempt: $attempt,
            payment: $payment,
            order: $order,
            amountMinor: 6401,
            currency: 'USD',
            metadata: $metadata,
        ))->toBeFalse()
        ->and($validator->matchesAttempt(
            attempt: $attempt,
            payment: $payment,
            order: $order,
            amountMinor: 6400,
            currency: 'SAR',
            metadata: $metadata,
        ))->toBeFalse();
});
