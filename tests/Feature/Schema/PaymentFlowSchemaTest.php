<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\UserRole;
use App\Enums\WebhookEventStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\PaymentGateway;
use App\Models\Product;
use App\Models\Refund;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

function createPaymentFlowRecords(): array
{
    $user = User::factory()->create();

    $product = Product::create([
        'created_by' => $user->id,
        'name' => 'Demo Product',
        'slug' => 'demo-product',
        'description' => 'A product used for schema validation.',
        'price' => 1999,
        'currency' => 'USD',
        'image' => 'products/demo.png',
        'is_active' => true,
    ]);

    $order = Order::create([
        'user_id' => $user->id,
        'order_number' => 'ORD-0001',
        'status' => 'pending',
        'subtotal' => 3998,
        'discount_amount' => 0,
        'total_amount' => 3998,
        'currency' => 'USD',
        'customer_email' => 'customer@example.com',
    ]);

    $orderItem = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'unit_price' => 1999,
        'quantity' => 2,
        'total_price' => 3998,
    ]);

    $gateway = PaymentGateway::create([
        'code' => 'demo-gateway',
        'name' => 'Demo Gateway',
        'is_active' => true,
        'supported_currencies' => ['USD'],
        'settings' => ['mode' => 'sandbox'],
    ]);

    $payment = Payment::create([
        'order_id' => $order->id,
        'payment_number' => 'PAY-0001',
        'amount' => 3998,
        'currency' => 'USD',
        'status' => 'pending',
        'metadata' => ['source' => 'test'],
    ]);

    $attempt = PaymentAttempt::create([
        'payment_id' => $payment->id,
        'gateway_id' => $gateway->id,
        'attempt_number' => 1,
        'status' => 'pending',
        'gateway_reference' => 'gw-ref-1',
        'idempotency_key' => 'idem-1',
        'checkout_url' => 'https://example.test/checkout',
        'request_data' => ['card' => 'redacted'],
        'response_data' => ['status' => 'pending'],
    ]);

    $refund = Refund::create([
        'payment_id' => $payment->id,
        'payment_attempt_id' => $attempt->id,
        'gateway_refund_id' => 'gw-refund-1',
        'amount' => 1000,
        'currency' => 'USD',
        'status' => 'pending',
        'reason' => 'Partial refund',
        'idempotency_key' => 'refund-idem-1',
    ]);

    $webhookEvent = WebhookEvent::create([
        'gateway_id' => $gateway->id,
        'event_id' => 'evt-1',
        'event_type' => 'payment.succeeded',
        'payment_attempt_id' => $attempt->id,
        'payload' => ['event' => 'evt-1'],
        'status' => 'pending',
    ]);

    $refundWebhookEvent = WebhookEvent::create([
        'gateway_id' => $gateway->id,
        'event_id' => 'evt-2',
        'event_type' => 'refund.succeeded',
        'refund_id' => $refund->id,
        'payload' => ['event' => 'evt-2'],
        'status' => 'pending',
    ]);

    return compact(
        'user',
        'product',
        'order',
        'orderItem',
        'gateway',
        'payment',
        'attempt',
        'refund',
        'webhookEvent',
        'refundWebhookEvent',
    );
}

test('domain models use ULIDs, typed relationships, casts, and hidden attributes', function () {
    $records = createPaymentFlowRecords();

    foreach ($records as $model) {
        expect($model->id)->toBeString()->toHaveLength(26);
    }

    expect($records['user']->orders->contains($records['order']))->toBeTrue()
        ->and($records['user']->createdProducts->contains($records['product']))->toBeTrue()
        ->and($records['product']->creator->is($records['user']))->toBeTrue()
        ->and($records['order']->user->is($records['user']))->toBeTrue()
        ->and($records['order']->items->contains($records['orderItem']))->toBeTrue()
        ->and($records['order']->payments->contains($records['payment']))->toBeTrue()
        ->and($records['orderItem']->order->is($records['order']))->toBeTrue()
        ->and($records['orderItem']->product->is($records['product']))->toBeTrue()
        ->and($records['payment']->order->is($records['order']))->toBeTrue()
        ->and($records['payment']->attempts->contains($records['attempt']))->toBeTrue()
        ->and($records['payment']->refunds->contains($records['refund']))->toBeTrue()
        ->and($records['attempt']->payment->is($records['payment']))->toBeTrue()
        ->and($records['attempt']->gateway->is($records['gateway']))->toBeTrue()
        ->and($records['attempt']->refunds->contains($records['refund']))->toBeTrue()
        ->and($records['attempt']->webhookEvents->contains($records['webhookEvent']))->toBeTrue()
        ->and($records['gateway']->attempts->contains($records['attempt']))->toBeTrue()
        ->and($records['gateway']->webhookEvents->contains($records['webhookEvent']))->toBeTrue()
        ->and($records['gateway']->webhookEvents->contains($records['refundWebhookEvent']))->toBeTrue()
        ->and($records['refund']->payment->is($records['payment']))->toBeTrue()
        ->and($records['refund']->paymentAttempt->is($records['attempt']))->toBeTrue()
        ->and($records['refund']->webhookEvents->contains($records['refundWebhookEvent']))->toBeTrue()
        ->and($records['webhookEvent']->gateway->is($records['gateway']))->toBeTrue()
        ->and($records['webhookEvent']->paymentAttempt->is($records['attempt']))->toBeTrue()
        ->and($records['webhookEvent']->refund)->toBeNull()
        ->and($records['refundWebhookEvent']->refund->is($records['refund']))->toBeTrue()
        ->and($records['refundWebhookEvent']->paymentAttempt)->toBeNull();

    expect($records['product']->is_active)->toBeTrue()
        ->and($records['order']->subtotal)->toBe(3998)
        ->and($records['payment']->metadata)->toBe(['source' => 'test'])
        ->and($records['gateway']->supported_currencies)->toBe(['USD'])
        ->and($records['attempt']->request_data)->toBe(['card' => 'redacted'])
        ->and($records['webhookEvent']->payload)->toBe(['event' => 'evt-1'])
        ->and($records['attempt']->toArray())->not->toHaveKeys(['request_data', 'response_data'])
        ->and($records['webhookEvent']->toArray())->not->toHaveKeys(['payload']);
});

test('enum columns are cast to status and role enums', function () {
    $records = createPaymentFlowRecords();

    expect($records['user']->role)->toBe(UserRole::Customer)
        ->and($records['order']->status)->toBe(OrderStatus::Pending)
        ->and($records['payment']->status)->toBe(PaymentStatus::Pending)
        ->and($records['attempt']->status)->toBe(PaymentAttemptStatus::Pending)
        ->and($records['refund']->status)->toBe(RefundStatus::Pending)
        ->and($records['webhookEvent']->status)->toBe(WebhookEventStatus::Pending);

    $admin = User::factory()->admin()->create();

    expect($admin->role)->toBe(UserRole::Admin)
        ->and(User::factory()->create()->role)->toBe(UserRole::Customer);
});

test('payment attempts and notifications use expected schema indexes', function () {
    $attemptIndexes = collect(Schema::getIndexes('payment_attempts'));
    $orderIndexes = collect(Schema::getIndexes('orders'));
    $notificationIndexes = collect(Schema::getIndexes('notifications'));

    expect($attemptIndexes->contains(
        fn (array $index): bool => $index['columns'] === ['payment_id', 'status'],
    ))->toBeTrue()
        ->and($orderIndexes->contains(
            fn (array $index): bool => $index['columns'] === ['user_id', 'status'],
        ))->toBeTrue()
        ->and($orderIndexes->contains(
            fn (array $index): bool => $index['columns'] === ['user_id', 'created_at'],
        ))->toBeTrue()
        ->and($notificationIndexes->contains(
            fn (array $index): bool => $index['columns'] === ['notifiable_type', 'notifiable_id'],
        ))->toBeTrue();
});

test('historical and financial records use soft deletes without cascading deletion', function () {
    $records = createPaymentFlowRecords();

    $records['product']->delete();
    $records['attempt']->delete();

    $orderItem = $records['orderItem']->fresh();

    expect(Product::find($records['product']->id))->toBeNull()
        ->and(Product::withTrashed()->find($records['product']->id))->not->toBeNull()
        ->and($orderItem->product_id)->toBe($records['product']->id)
        ->and($orderItem->product_name)->toBe('Demo Product')
        ->and($orderItem->product->is($records['product']))->toBeTrue()
        ->and($orderItem->product->trashed())->toBeTrue()
        ->and(PaymentAttempt::find($records['attempt']->id))->toBeNull()
        ->and(PaymentAttempt::withTrashed()->find($records['attempt']->id))->not->toBeNull()
        ->and($records['webhookEvent']->fresh()->payment_attempt_id)->toBe($records['attempt']->id);
});

test('financial identifiers remain unique after soft deletion', function () {
    $records = createPaymentFlowRecords();

    $records['webhookEvent']->delete();
    $records['refund']->delete();
    $records['attempt']->delete();

    expect(fn () => WebhookEvent::create([
        'gateway_id' => $records['gateway']->id,
        'event_id' => 'evt-1',
        'event_type' => 'payment.succeeded',
        'payload' => ['event' => 'evt-1'],
    ]))->toThrow(QueryException::class);

    expect(fn () => Refund::create([
        'payment_id' => $records['payment']->id,
        'payment_attempt_id' => $records['attempt']->id,
        'amount' => 1000,
        'currency' => 'USD',
        'idempotency_key' => 'refund-idem-1',
    ]))->toThrow(QueryException::class);

    expect(fn () => PaymentAttempt::create([
        'payment_id' => $records['payment']->id,
        'gateway_id' => $records['gateway']->id,
        'attempt_number' => 1,
        'idempotency_key' => 'idem-2',
    ]))->toThrow(QueryException::class);

    expect(fn () => PaymentAttempt::create([
        'payment_id' => $records['payment']->id,
        'gateway_id' => $records['gateway']->id,
        'attempt_number' => 2,
        'idempotency_key' => 'idem-1',
    ]))->toThrow(QueryException::class);

    expect(fn () => PaymentAttempt::create([
        'payment_id' => $records['payment']->id,
        'gateway_id' => $records['gateway']->id,
        'attempt_number' => 2,
        'gateway_reference' => 'gw-ref-1',
        'idempotency_key' => 'idem-2',
    ]))->toThrow(QueryException::class);
});

test('refunds require a payment attempt reference', function () {
    $records = createPaymentFlowRecords();

    expect(fn () => Refund::create([
        'payment_id' => $records['payment']->id,
        'amount' => 500,
        'currency' => 'USD',
        'idempotency_key' => 'refund-without-attempt',
    ]))->toThrow(QueryException::class);
});

test('products require a creator and protect the creator from permanent deletion', function () {
    $creator = User::factory()->create();

    $product = Product::create([
        'created_by' => $creator->id,
        'name' => 'Creator Product',
        'slug' => 'creator-product',
        'price' => 500,
        'currency' => 'USD',
    ]);

    expect($product->creator->is($creator))->toBeTrue()
        ->and($creator->createdProducts->contains($product))->toBeTrue();

    $creator->delete();

    expect($creator->trashed())->toBeTrue()
        ->and($product->fresh()->creator?->is($creator))->toBeTrue();

    expect(fn () => $creator->forceDelete())->toThrow(QueryException::class);

    expect(fn () => Product::create([
        'name' => 'Missing Creator',
        'slug' => 'missing-creator',
        'price' => 500,
        'currency' => 'USD',
    ]))->toThrow(QueryException::class);
});

test('users support sanctum tokens with ulid polymorphic references', function () {
    $user = User::factory()->create();

    $token = $user->createToken('test-token');
    $record = $token->accessToken->fresh();

    expect($record->tokenable_id)->toBe($user->id)
        ->and($record->tokenable_id)->toHaveLength(26)
        ->and($record->tokenable->is($user))->toBeTrue();
});

test('orders require an owning user', function () {
    expect(fn () => Order::create([
        'order_number' => 'ORD-0002',
        'status' => 'pending',
        'subtotal' => 1000,
        'discount_amount' => 0,
        'total_amount' => 1000,
        'currency' => 'USD',
        'customer_email' => 'customer@example.com',
    ]))->toThrow(QueryException::class);
});
