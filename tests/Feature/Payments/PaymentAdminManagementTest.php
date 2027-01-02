<?php

use App\Contracts\Payments\PaymentGateway;
use App\Data\Payments\CheckoutSessionRequest;
use App\Data\Payments\CheckoutSessionResult;
use App\Data\Payments\GatewayCapabilities;
use App\Data\Payments\PaymentResult;
use App\Data\Payments\RefundRequest;
use App\Data\Payments\RefundResult;
use App\Data\Payments\RefundRetrievalResult;
use App\Data\Payments\WebhookResult;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\WebhookEventStatus;
use App\Livewire\Dashboard\Payments\Index as PaymentIndex;
use App\Livewire\Dashboard\Webhooks\Index as WebhookIndex;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGateway as PaymentGatewayRecord;
use App\Models\Refund;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Notifications\PaymentSucceededNotification;
use App\Services\Payments\GatewayReadinessService;
use App\Services\Payments\InitiatePaymentService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\OrderTestHelpers;

it('searches, filters, and restricts dashboard payments', function () {
    $admin = User::factory()->admin()->create();
    $alphaCustomer = User::factory()->create(['name' => 'Alpha Customer', 'email' => 'alpha@example.com']);
    $betaCustomer = User::factory()->create(['name' => 'Beta Customer', 'email' => 'beta@example.com']);
    $alphaOrder = Order::factory()->for($alphaCustomer)->create(['order_number' => 'ORD-ALPHA-001']);
    $betaOrder = Order::factory()->for($betaCustomer)->create(['order_number' => 'ORD-BETA-002']);
    $alpha = OrderTestHelpers::attachPaymentAttempt($alphaOrder, PaymentStatus::Succeeded, PaymentAttemptStatus::Succeeded);
    $beta = OrderTestHelpers::attachPaymentAttempt($betaOrder, PaymentStatus::Failed, PaymentAttemptStatus::Failed);
    $alpha['payment']->update(['payment_number' => 'PAY-ALPHA-001']);
    $beta['payment']->update(['payment_number' => 'PAY-BETA-002']);
    $alpha['attempt']->update(['gateway_reference' => 'cs_alpha_ref']);
    $beta['attempt']->update(['gateway_reference' => 'cs_beta_ref']);

    $component = Livewire::actingAs($admin, 'admin')->test(PaymentIndex::class)
        ->assertSee('PAY-ALPHA-001')
        ->assertSee('PAY-BETA-002')
        ->assertDontSee('cs_alpha_ref')
        ->assertDontSee('محاولات الدفع والبوابة')
        ->set('search', 'cs_alpha_ref')
        ->assertSee('PAY-ALPHA-001')
        ->assertDontSee('PAY-BETA-002')
        ->set('search', 'ORD-ALPHA-001')
        ->assertSee('PAY-ALPHA-001')
        ->assertDontSee('PAY-BETA-002')
        ->set('search', 'alpha@example.com')
        ->assertSee('PAY-ALPHA-001')
        ->assertDontSee('PAY-BETA-002')
        ->set('search', 'Alpha Customer')
        ->assertSee('PAY-ALPHA-001')
        ->assertDontSee('PAY-BETA-002')
        ->call('applyFilters', 'succeeded', $alpha['gateway']->getKey(), '', '')
        ->assertSee('PAY-ALPHA-001')
        ->assertDontSee('PAY-BETA-002');

    expect($component->instance()->statistics())->toBe([
        'total' => 2,
        'processing' => 0,
        'succeeded' => 1,
        'failed' => 1,
    ]);

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.payments.index', ['q' => 'PAY-ALPHA-001']))
        ->assertOk()
        ->assertSee('PAY-ALPHA-001')
        ->assertDontSee('PAY-BETA-002');

    $this->actingAs(User::factory()->create(), 'admin')
        ->get(route('dashboard.payments.index'))
        ->assertForbidden();

    Livewire::actingAs(User::factory()->create(), 'admin')
        ->test(PaymentIndex::class)
        ->assertForbidden();
});

it('shows the latest attempt gateway for payments in the admin listing', function () {
    $admin = User::factory()->admin()->create();
    $order = Order::factory()->create();
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Failed, PaymentAttemptStatus::Failed);
    $records['gateway']->update(['name' => 'First Gateway']);
    $records['payment']->update(['payment_number' => 'PAY-GATEWAY-FIRST']);

    $secondGateway = PaymentGatewayRecord::query()->create([
        'code' => 'second-listing-gateway',
        'name' => 'Second Gateway',
        'is_active' => true,
        'supported_currencies' => ['USD'],
        'settings' => null,
    ]);
    $records['payment']->attempts()->create([
        'gateway_id' => $secondGateway->getKey(),
        'attempt_number' => 2,
        'status' => PaymentAttemptStatus::Failed,
        'gateway_reference' => 'ref-second-listing',
        'idempotency_key' => 'idem-second-listing',
    ]);

    $attemptlessOrder = Order::factory()->create();
    Payment::create([
        'order_id' => $attemptlessOrder->getKey(),
        'payment_number' => 'PAY-GATEWAY-NONE',
        'amount' => $attemptlessOrder->total_amount,
        'currency' => $attemptlessOrder->currency,
        'status' => PaymentStatus::Pending,
    ]);

    $component = Livewire::actingAs($admin, 'admin')->test(PaymentIndex::class)
        ->assertSee('PAY-GATEWAY-FIRST')
        ->assertSee('Second Gateway')
        ->assertSee('آخر محاولة #2')
        ->assertSee('PAY-GATEWAY-NONE');

    $rowHtml = (string) Str::of($component->html())
        ->after('wire:key="admin-payment-'.$records['payment']->getKey().'"')
        ->before('</tr>');

    expect($rowHtml)
        ->toContain('Second Gateway')
        ->not->toContain('First Gateway');
});

it('shows safe payment details without provider payloads or a notifications card and links associated records', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create(['name' => 'Detail Buyer', 'email' => 'detail-buyer@example.com']);
    $order = Order::factory()->for($customer)->create([
        'order_number' => 'ORD-DETAIL-001',
        'customer_email' => 'detail-buyer@example.com',
    ]);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Failed, PaymentAttemptStatus::Failed);
    $payment = $records['payment'];
    $payment->update(['payment_number' => 'PAY-DETAIL-001']);
    $records['gateway']->update([
        'code' => 'stripe',
        'name' => 'Stripe',
        'settings' => ['private_setting' => 'never-detail-setting'],
    ]);
    $records['attempt']->forceFill([
        'gateway_reference' => 'cs_detail_safe_ref',
        'error_code' => 'card_declined',
        'error_message' => 'تم رفض البطاقة من المزود.',
        'request_data' => ['api_secret' => 'never-detail-request'],
        'response_data' => ['private_provider' => 'never-detail-response'],
    ])->save();

    $refund = Refund::create([
        'payment_id' => $payment->getKey(),
        'payment_attempt_id' => $records['attempt']->getKey(),
        'gateway_refund_id' => 're_detail_safe_ref',
        'amount' => 2500,
        'currency' => $payment->currency,
        'status' => RefundStatus::Failed,
        'reason' => 'طلب اختبار الاسترداد',
        'idempotency_key' => 'refund-detail-idem',
    ]);

    $event = WebhookEvent::create([
        'gateway_id' => $records['gateway']->getKey(),
        'event_id' => 'evt_detail_safe',
        'event_type' => 'checkout.session.async_payment_failed',
        'payment_attempt_id' => $records['attempt']->getKey(),
        'payload' => [
            'payment_reference' => 'cs_detail_safe_ref',
            'payment_status' => 'failed',
            'raw_secret' => 'never-detail-webhook',
        ],
        'status' => WebhookEventStatus::Processed,
        'attempts' => 1,
    ]);

    $refundEvent = WebhookEvent::create([
        'gateway_id' => $records['gateway']->getKey(),
        'event_id' => 'evt_detail_refund_only',
        'event_type' => 'refund.updated',
        'refund_id' => $refund->getKey(),
        'payload' => ['refund_reference' => 're_detail_safe_ref'],
        'status' => WebhookEventStatus::Processed,
        'attempts' => 1,
    ]);

    $customer->notifications()->create([
        'id' => (string) Str::ulid(),
        'type' => PaymentSucceededNotification::class,
        'data' => [
            'title' => 'تأكيد الدفع',
            'message' => 'تم دفع الطلب ORD-DETAIL-001 بنجاح.',
            'payment_number' => 'PAY-DETAIL-001',
        ],
        'read_at' => null,
    ]);

    $this->actingAs($customer, 'web')
        ->get(route('dashboard.payments.show', $payment))
        ->assertRedirect(route('admin.login'));

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.payments.show', $payment))
        ->assertOk()
        ->assertSee('PAY-DETAIL-001')
        ->assertSee('ORD-DETAIL-001')
        ->assertSee('Detail Buyer')
        ->assertSee('detail-buyer@example.com')
        ->assertSee('cs_detail_safe_ref')
        ->assertSee('card_declined')
        ->assertSee('تم رفض البطاقة من المزود.')
        ->assertSee('re_detail_safe_ref')
        ->assertSee('فشل الدفع بعد المعالجة')
        ->assertSee('checkout.session.async_payment_failed')
        ->assertSee('تم تحديث الاسترداد')
        ->assertSee('refund.updated')
        ->assertDontSee('الإشعارات المرتبطة')
        ->assertDontSee('تأكيد الدفع')
        ->assertSee(route('dashboard.orders.show', $order), false)
        ->assertSee(route('dashboard.gateways.webhooks.show', $event), false)
        ->assertSee(route('dashboard.gateways.webhooks.show', $refundEvent), false)
        ->assertDontSee('never-detail-setting')
        ->assertDontSee('never-detail-request')
        ->assertDontSee('never-detail-response')
        ->assertDontSee('never-detail-webhook');

    $paymentDetailsHtml = $this->get(route('dashboard.payments.show', $payment))->getContent();

    expect(substr_count($paymentDetailsHtml, route('dashboard.gateways.webhooks.show', $event)))->toBe(1);
});

it('searches and filters webhook events by event, payment, and order references', function () {
    $admin = User::factory()->admin()->create();
    $alphaOrder = Order::factory()->create(['order_number' => 'ORD-WEBHOOK-ALPHA']);
    $betaOrder = Order::factory()->create(['order_number' => 'ORD-WEBHOOK-BETA']);
    $alpha = OrderTestHelpers::attachPaymentAttempt($alphaOrder, PaymentStatus::Failed, PaymentAttemptStatus::Failed);
    $beta = OrderTestHelpers::attachPaymentAttempt($betaOrder, PaymentStatus::Failed, PaymentAttemptStatus::Failed);
    $alpha['payment']->update(['payment_number' => 'PAY-WEBHOOK-ALPHA']);
    $beta['payment']->update(['payment_number' => 'PAY-WEBHOOK-BETA']);
    $alpha['attempt']->update(['gateway_reference' => 'cs_webhook_alpha_ref']);
    $beta['attempt']->update(['gateway_reference' => 'cs_webhook_beta_ref']);

    WebhookEvent::create([
        'gateway_id' => $alpha['gateway']->getKey(),
        'event_id' => 'evt_search_alpha_unique',
        'event_type' => 'checkout.session.async_payment_failed',
        'payment_attempt_id' => $alpha['attempt']->getKey(),
        'payload' => ['payment_reference' => 'cs_webhook_alpha_ref'],
        'status' => WebhookEventStatus::Failed,
        'attempts' => 2,
    ]);
    WebhookEvent::create([
        'gateway_id' => $beta['gateway']->getKey(),
        'event_id' => 'evt_search_beta_unique',
        'event_type' => 'checkout.session.expired',
        'payment_attempt_id' => $beta['attempt']->getKey(),
        'payload' => ['payment_reference' => 'cs_webhook_beta_ref'],
        'status' => WebhookEventStatus::Processed,
        'attempts' => 1,
    ]);

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.gateways.webhooks', ['q' => 'evt_search_alpha_unique']))
        ->assertOk()
        ->assertSee('PAY-WEBHOOK-ALPHA')
        ->assertDontSee('PAY-WEBHOOK-BETA');

    $this->get(route('dashboard.gateways.webhooks', ['q' => 'ORD-WEBHOOK-ALPHA']))
        ->assertOk()
        ->assertSee('PAY-WEBHOOK-ALPHA')
        ->assertDontSee('PAY-WEBHOOK-BETA');

    $this->get(route('dashboard.gateways.webhooks', ['q' => 'cs_webhook_alpha_ref']))
        ->assertOk()
        ->assertSee('PAY-WEBHOOK-ALPHA')
        ->assertDontSee('PAY-WEBHOOK-BETA');

    $this->get(route('dashboard.gateways.webhooks', ['status' => 'failed']))
        ->assertOk()
        ->assertSee('PAY-WEBHOOK-ALPHA')
        ->assertDontSee('PAY-WEBHOOK-BETA');

    $this->get(route('dashboard.gateways.webhooks', ['event_type' => 'checkout.session.expired']))
        ->assertOk()
        ->assertSee('PAY-WEBHOOK-BETA')
        ->assertDontSee('PAY-WEBHOOK-ALPHA')
        ->assertSee('انتهت صلاحية جلسة الدفع');
});

it('keeps webhook search and filters independent while applying exact event type filters with readable labels', function () {
    $admin = User::factory()->admin()->create();
    $gateway = PaymentGatewayRecord::query()->create([
        'code' => 'webhook-filter-test',
        'name' => 'Webhook Filter Gateway',
        'is_active' => true,
        'supported_currencies' => ['USD'],
        'settings' => null,
    ]);

    WebhookEvent::create([
        'gateway_id' => $gateway->getKey(),
        'event_id' => 'evt_checkout_expired_filter',
        'event_type' => 'checkout.session.expired',
        'payload' => [],
        'status' => WebhookEventStatus::Processed,
    ]);
    WebhookEvent::create([
        'gateway_id' => $gateway->getKey(),
        'event_id' => 'evt_checkout_completed_filter',
        'event_type' => 'checkout.session.completed',
        'payload' => [],
        'status' => WebhookEventStatus::Processed,
    ]);

    $component = Livewire::actingAs($admin, 'admin')->test(WebhookIndex::class)
        ->assertSee('اكتملت جلسة الدفع')
        ->assertSee('انتهت صلاحية جلسة الدفع')
        ->assertSee('كل البوابات')
        ->assertSee('@click="applyFilters()"', false)
        ->assertDontSee('<form', false)
        ->set('search', 'evt_checkout_expired_filter')
        ->assertSee('evt_checkout_expired_filter')
        ->call('applyFilters', '', '', 'checkout.session.expired')
        ->assertSet('search', 'evt_checkout_expired_filter')
        ->assertSet('eventType', 'checkout.session.expired')
        ->assertSee('evt_checkout_expired_filter')
        ->assertDontSee('evt_checkout_completed_filter')
        ->set('search', '')
        ->call('applyFilters', '', '', 'checkout.session.completed')
        ->assertSee('evt_checkout_completed_filter')
        ->assertDontSee('evt_checkout_expired_filter');
});

it('associates parsed PaymentIntent webhook events with their attempt and lists them on payment details', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['total_amount' => 6400, 'currency' => 'USD']);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Processing, PaymentAttemptStatus::Processing);
    $records['gateway']->update(['code' => 'stripe', 'name' => 'Stripe']);
    $records['attempt']->update(['gateway_reference' => 'cs_intent_related']);

    $unrelatedOrder = Order::factory()->for($customer)->create(['total_amount' => 1500, 'currency' => 'USD']);
    $unrelated = OrderTestHelpers::attachPaymentAttempt($unrelatedOrder, PaymentStatus::Failed, PaymentAttemptStatus::Failed);
    WebhookEvent::create([
        'gateway_id' => $unrelated['gateway']->getKey(),
        'event_id' => 'evt_unrelated_payment_detail',
        'event_type' => 'charge.unrelated',
        'payment_attempt_id' => $unrelated['attempt']->getKey(),
        'payload' => [],
        'status' => WebhookEventStatus::Failed,
    ]);

    $secret = 'whsec_intent_related_placeholder';
    config(['services.stripe.webhook_secret' => $secret]);
    $payload = json_encode([
        'id' => 'evt_intent_related',
        'object' => 'event',
        'type' => 'payment_intent.succeeded',
        'livemode' => false,
        'data' => ['object' => [
            'id' => 'pi_intent_related',
            'object' => 'payment_intent',
            'amount' => 6400,
            'currency' => 'usd',
            'metadata' => [
                'order_id' => (string) $order->getKey(),
                'payment_id' => (string) $records['payment']->getKey(),
                'payment_attempt_id' => (string) $records['attempt']->getKey(),
                'private_note' => 'never-render-intent-metadata',
            ],
        ]],
    ], JSON_THROW_ON_ERROR);
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

    $this->call('POST', route('webhooks.stripe'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
    ], $payload)->assertOk()->assertJson(['received' => true]);

    $event = WebhookEvent::query()->where('event_id', 'evt_intent_related')->sole();

    expect($event->status)->toBe(WebhookEventStatus::Ignored)
        ->and($event->payment_attempt_id)->toBe($records['attempt']->getKey())
        ->and($event->payload['payment_intent_reference'])->toBe('pi_intent_related')
        ->and($event->payload['metadata'])->not->toHaveKey('private_note')
        ->and($event->payload['metadata']['payment_attempt_id'])->toBe((string) $records['attempt']->getKey())
        ->and($records['attempt']->fresh()->status)->toBe(PaymentAttemptStatus::Processing)
        ->and($records['payment']->fresh()->status)->toBe(PaymentStatus::Processing);

    $historicalEvent = WebhookEvent::create([
        'gateway_id' => $records['gateway']->getKey(),
        'event_id' => 'evt_intent_related_historical',
        'event_type' => 'payment_intent.succeeded',
        'payload' => [],
        'status' => WebhookEventStatus::Ignored,
        'attempts' => 1,
        'processed_at' => now(),
    ]);
    $replayPayload = str_replace('evt_intent_related', 'evt_intent_related_historical', $payload);
    $replaySignature = hash_hmac('sha256', $timestamp.'.'.$replayPayload, $secret);

    $this->call('POST', route('webhooks.stripe'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$replaySignature}",
    ], $replayPayload)->assertOk()->assertJson(['received' => true]);

    expect($historicalEvent->fresh()->payment_attempt_id)->toBe($records['attempt']->getKey());

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.payments.show', $records['payment']))
        ->assertOk()
        ->assertSee('إشعار معلوماتي: نجحت نية الدفع (لا يغيّر حالة الطلب)')
        ->assertDontSee('تم تأكيد الدفع بنجاح')
        ->assertSee('payment_intent.succeeded')
        ->assertSee(route('dashboard.gateways.webhooks.show', $event), false)
        ->assertSee(route('dashboard.gateways.webhooks.show', $historicalEvent), false)
        ->assertDontSee('charge.unrelated')
        ->assertDontSee('evt_unrelated_payment_detail')
        ->assertDontSee('never-render-intent-metadata');
});

it('shows safe webhook event details with linked payment, attempt, and refund', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create(['name' => 'Webhook Buyer', 'email' => 'webhook-buyer@example.com']);
    $order = Order::factory()->for($customer)->create(['order_number' => 'ORD-WEBHOOK-DETAIL-001']);
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Succeeded, PaymentAttemptStatus::Succeeded);
    $payment = $records['payment'];
    $attempt = $records['attempt'];
    $payment->update(['payment_number' => 'PAY-WEBHOOK-DETAIL-001']);
    $records['gateway']->update([
        'code' => 'stripe',
        'name' => 'Stripe',
        'settings' => ['private_setting' => 'never-webhook-gateway-setting'],
    ]);
    $attempt->update(['gateway_reference' => 'cs_webhook_detail_ref']);

    $receivedAt = Carbon::parse('2026-03-15 10:30:00');
    $processedAt = Carbon::parse('2026-03-15 10:31:00');

    $refund = Refund::create([
        'payment_id' => $payment->getKey(),
        'payment_attempt_id' => $attempt->getKey(),
        'gateway_refund_id' => 're_webhook_detail_ref',
        'amount' => 2500,
        'currency' => $payment->currency,
        'status' => RefundStatus::Failed,
        'reason' => 'طلب اختبار حدث الويب هوك',
        'idempotency_key' => 'webhook-detail-refund-idem',
        'processed_at' => $processedAt,
    ]);
    $refund->forceFill(['created_at' => $receivedAt])->save();

    $event = WebhookEvent::create([
        'gateway_id' => $records['gateway']->getKey(),
        'event_id' => 'evt_webhook_detail_safe',
        'event_type' => 'checkout.session.async_payment_failed',
        'payment_attempt_id' => $attempt->getKey(),
        'refund_id' => $refund->getKey(),
        'payload' => [
            'payment_reference' => 'cs_webhook_detail_ref',
            'refund_reference' => 're_webhook_detail_ref',
            'payment_status' => 'succeeded',
            'refund_status' => 'failed',
            'amount_minor' => 2500,
            'currency' => $payment->currency,
            'payment_intent_reference' => 'pi_webhook_detail',
            'metadata' => [
                'order_id' => $order->getKey(),
                'payment_id' => $payment->getKey(),
                'payment_attempt_id' => $attempt->getKey(),
                'secret_metadata' => 'never-webhook-metadata-secret',
            ],
            'raw_secret' => 'never-webhook-raw-secret',
            'provider_customer' => 'never-webhook-provider-customer',
        ],
        'status' => WebhookEventStatus::Failed,
        'attempts' => 2,
        'processed_at' => $processedAt,
        'last_error' => 'فشل معالجة الحدث من المزود.',
    ]);
    $event->forceFill(['created_at' => $receivedAt])->save();

    $this->get(route('dashboard.gateways.webhooks.show', $event))
        ->assertRedirect(route('admin.login'));

    $this->actingAs($customer, 'web')
        ->get(route('dashboard.gateways.webhooks.show', $event))
        ->assertRedirect(route('admin.login'));

    $this->actingAs(User::factory()->create(), 'admin')
        ->get(route('dashboard.gateways.webhooks.show', $event))
        ->assertForbidden();

    $receivedLabel = $receivedAt->copy()->locale('ar')->translatedFormat('j F Y، H:i');
    $processedLabel = $processedAt->copy()->locale('ar')->translatedFormat('j F Y، H:i');

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.gateways.webhooks.show', $event))
        ->assertOk()
        ->assertSee('evt_webhook_detail_safe')
        ->assertSee('فشل الدفع بعد المعالجة')
        ->assertSee('checkout.session.async_payment_failed')
        ->assertSee('Stripe')
        ->assertSee('stripe')
        ->assertSee('PAY-WEBHOOK-DETAIL-001')
        ->assertSee('ORD-WEBHOOK-DETAIL-001')
        ->assertSee('cs_webhook_detail_ref')
        ->assertSee('re_webhook_detail_ref')
        ->assertSee('المحاولة #1')
        ->assertSee('25.00 USD')
        ->assertSee($receivedLabel)
        ->assertSee($processedLabel)
        ->assertSee('فشل معالجة الحدث من المزود.')
        ->assertSee('مرجع الدفع لدى المزود')
        ->assertSee('مرجع الاسترداد لدى المزود')
        ->assertSee('حالة الدفع في الحدث')
        ->assertSee('حالة الاسترداد في الحدث')
        ->assertSee('المبلغ بالوحدات الصغرى')
        ->assertSee('pi_webhook_detail')
        ->assertSee((string) $order->getKey())
        ->assertSee((string) $payment->getKey())
        ->assertSee((string) $attempt->getKey())
        ->assertSee(route('dashboard.payments.show', $payment), false)
        ->assertSee(route('dashboard.orders.show', $order), false)
        ->assertSee(route('dashboard.gateways.webhooks'), false)
        ->assertDontSee('never-webhook-gateway-setting')
        ->assertDontSee('never-webhook-metadata-secret')
        ->assertDontSee('never-webhook-raw-secret')
        ->assertDontSee('never-webhook-provider-customer');
});

it('renders webhook event details gracefully when relations and safe payload are missing', function () {
    $admin = User::factory()->admin()->create();
    $gateway = PaymentGatewayRecord::query()->create([
        'code' => 'unlinked-webhooks',
        'name' => 'Unlinked Webhooks',
        'is_active' => true,
        'supported_currencies' => ['USD'],
        'settings' => null,
    ]);
    $event = WebhookEvent::create([
        'gateway_id' => $gateway->getKey(),
        'event_id' => 'evt_unlinked_graceful',
        'event_type' => 'charge.unknown',
        'payment_attempt_id' => null,
        'refund_id' => null,
        'payload' => [],
        'status' => WebhookEventStatus::Pending,
        'attempts' => 0,
        'processed_at' => null,
    ]);

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.gateways.webhooks.show', $event))
        ->assertOk()
        ->assertSee('evt_unlinked_graceful')
        ->assertSee('نوع حدث آخر')
        ->assertSee('charge.unknown')
        ->assertSee('Unlinked Webhooks')
        ->assertSee('غير مرتبط بعملية دفع.')
        ->assertSee('غير مرتبطة بمحاولة دفع.')
        ->assertSee('لا يوجد استرداد مرتبط بهذا الحدث.')
        ->assertSee('لا توجد بيانات آمنة مسجلة لهذا الحدث.');
});

it('blocks activation and reports readiness for an unregistered gateway adapter', function () {
    $admin = User::factory()->admin()->create();
    $gateway = PaymentGatewayRecord::query()->create([
        'code' => 'unregistered-provider',
        'name' => 'Unregistered Provider',
        'is_active' => false,
        'supported_currencies' => ['USD'],
        'settings' => null,
    ]);

    $capabilities = app(GatewayReadinessService::class)->for($gateway);

    expect($capabilities->available)->toBeFalse()
        ->and($capabilities->configurationIssues)->toContain('adapter_missing');

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.gateways.index'))
        ->assertOk()
        ->assertSee('Unregistered Provider')
        ->assertSee('لا يوجد موصل دفع متاح لهذه البوابة.');

    $this->patch(route('dashboard.gateways.toggle', $gateway), ['active' => true])
        ->assertSessionHasErrors();

    expect($gateway->fresh()->is_active)->toBeFalse();
});

it('uses adapter capabilities for gateway currency display', function () {
    config([
        'services.stripe.mode' => 'sandbox',
        'services.stripe.secret' => 'sk_test_dashboard_placeholder',
        'services.stripe.webhook_secret' => 'whsec_dashboard_placeholder',
        'payment.supported_currencies' => ['USD', 'SAR', 'YER'],
    ]);
    $admin = User::factory()->admin()->create();
    PaymentGatewayRecord::query()->create([
        'code' => 'stripe',
        'name' => 'Stripe',
        'is_active' => true,
        'supported_currencies' => ['USD'],
        'settings' => null,
    ]);

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.gateways.index'))
        ->assertOk()
        ->assertSee('SAR')
        ->assertSee('YER');
});

it('resolves a configured gateway adapter without modifying shared payment services', function () {
    config([
        'payment.gateway_adapters.wallet-test' => PaymentExtensibilityFakeGateway::class,
        'payment.default_gateway' => 'wallet-test',
        'payment.supported_currencies' => ['USD'],
    ]);
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['total_amount' => 4500, 'currency' => 'USD']);
    OrderTestHelpers::createOrderItem($order);
    $gateway = PaymentGatewayRecord::query()->create([
        'code' => 'wallet-test',
        'name' => 'Wallet Test',
        'is_active' => true,
        'supported_currencies' => ['USD'],
        'settings' => null,
    ]);

    expect(app(GatewayReadinessService::class)->for($gateway)->available)->toBeTrue();

    $attempt = app(InitiatePaymentService::class)->handle((string) $order->getKey(), $customer);

    expect($attempt->gateway_id)->toBe($gateway->getKey())
        ->and($attempt->gateway_reference)->toBe('wallet_ref_1')
        ->and($attempt->checkout_url)->toBe('https://wallet.example.test/checkout')
        ->and($attempt->payment->status)->toBe(PaymentStatus::Processing)
        ->and(Payment::query()->count())->toBe(1);
});

class PaymentExtensibilityFakeGateway implements PaymentGateway
{
    public function gatewayCode(): string
    {
        return 'wallet-test';
    }

    public function capabilities(): GatewayCapabilities
    {
        return new GatewayCapabilities(true, ['wallet'], ['USD']);
    }

    public function createCheckoutSession(CheckoutSessionRequest $request): PaymentResult
    {
        return new PaymentResult(
            accepted: true,
            providerReference: 'wallet_ref_1',
            checkoutUrl: 'https://wallet.example.test/checkout',
        );
    }

    public function retrieveCheckoutSession(string $providerReference): CheckoutSessionResult
    {
        throw new RuntimeException('Not used in this test.');
    }

    public function createRefund(RefundRequest $request): RefundResult
    {
        throw new RuntimeException('Not used in this test.');
    }

    public function retrieveRefund(string $providerReference): RefundRetrievalResult
    {
        throw new RuntimeException('Not used in this test.');
    }

    public function verifyWebhookSignature(string $payload, array $headers): bool
    {
        return false;
    }

    public function parseVerifiedWebhook(string $payload, array $headers): WebhookResult
    {
        throw new RuntimeException('Not used in this test.');
    }
}
