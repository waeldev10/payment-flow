<?php

namespace Tests\Support;

use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\WebhookEventStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\PaymentGateway;
use App\Models\Refund;
use App\Models\WebhookEvent;
use Illuminate\Support\Str;

class OrderTestHelpers
{
    /**
     * @return array{gateway: PaymentGateway, payment: Payment, attempt: PaymentAttempt}
     */
    public static function attachPaymentAttempt(
        Order $order,
        PaymentStatus $paymentStatus = PaymentStatus::Pending,
        PaymentAttemptStatus $attemptStatus = PaymentAttemptStatus::Pending,
    ): array {
        $gateway = PaymentGateway::create([
            'code' => 'test-gateway-'.Str::lower((string) Str::ulid()),
            'name' => 'Test Gateway',
            'is_active' => true,
            'supported_currencies' => [$order->currency],
            'settings' => [],
        ]);

        $payment = Payment::create([
            'order_id' => $order->getKey(),
            'payment_number' => 'PAY-'.Str::upper((string) Str::ulid()),
            'amount' => $order->total_amount,
            'currency' => $order->currency,
            'status' => $paymentStatus,
        ]);

        $attempt = PaymentAttempt::create([
            'payment_id' => $payment->getKey(),
            'gateway_id' => $gateway->getKey(),
            'attempt_number' => 1,
            'status' => $attemptStatus,
            'gateway_reference' => 'ref-'.Str::lower((string) Str::ulid()),
            'idempotency_key' => 'idem-'.Str::lower((string) Str::ulid()),
        ]);

        return compact('gateway', 'payment', 'attempt');
    }

    public static function createOrderItem(Order $order, string $name = 'Test Product', int $unitPrice = 1000, int $quantity = 1): OrderItem
    {
        return $order->items()->create([
            'product_id' => null,
            'product_name' => $name,
            'unit_price' => $unitPrice,
            'quantity' => $quantity,
            'total_price' => $unitPrice * $quantity,
        ]);
    }

    /**
     * @return array{gateway: PaymentGateway, payment: Payment, attempt: PaymentAttempt, refund: Refund, webhookEvent: WebhookEvent}
     */
    public static function attachFinancialHistory(
        Order $order,
        PaymentStatus $paymentStatus = PaymentStatus::Failed,
        PaymentAttemptStatus $attemptStatus = PaymentAttemptStatus::Failed,
    ): array {
        $records = self::attachPaymentAttempt($order, $paymentStatus, $attemptStatus);

        $refund = Refund::create([
            'payment_id' => $records['payment']->getKey(),
            'payment_attempt_id' => $records['attempt']->getKey(),
            'gateway_refund_id' => 'gw-refund-'.Str::lower((string) Str::ulid()),
            'amount' => $order->total_amount,
            'currency' => $order->currency,
            'status' => RefundStatus::Failed,
            'reason' => 'Test refund history',
            'idempotency_key' => 'refund-idem-'.Str::lower((string) Str::ulid()),
        ]);

        $webhookEvent = WebhookEvent::create([
            'gateway_id' => $records['gateway']->getKey(),
            'event_id' => 'evt-'.Str::lower((string) Str::ulid()),
            'event_type' => 'payment.failed',
            'payment_attempt_id' => $records['attempt']->getKey(),
            'payload' => ['status' => 'failed'],
            'status' => WebhookEventStatus::Pending,
        ]);

        return [...$records, 'refund' => $refund, 'webhookEvent' => $webhookEvent];
    }
}
