<?php

use App\Enums\WebhookEventStatus;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Models\WebhookEvent;

it('lists gateways without exposing settings and restricts gateway management to admins', function () {
    config(['services.stripe.mode' => 'sandbox', 'services.stripe.secret' => null, 'services.stripe.webhook_secret' => null]);
    $gateway = PaymentGateway::query()->create([
        'code' => 'stripe',
        'name' => 'Stripe',
        'is_active' => false,
        'supported_currencies' => ['USD'],
        'settings' => ['private_note' => 'never-render-this'],
    ]);
    $customer = User::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($customer, 'web')
        ->get(route('dashboard.gateways.index'))
        ->assertRedirect(route('admin.login'));

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.gateways.index'))
        ->assertOk()
        ->assertSee('Stripe')
        ->assertSee(__('payments.configuration_issues.secret_missing'))
        ->assertSee(__('payments.configuration_issues.webhook_secret_missing'))
        ->assertSee('تحتاج إعداداً')
        ->assertDontSee('never-render-this');

    $this->patch(route('dashboard.gateways.toggle', $gateway), ['active' => true])
        ->assertSessionHasErrors();

    expect($gateway->fresh()->is_active)->toBeFalse();
});

it('lists webhook event summaries and only renders allowlisted details to administrators', function () {
    $admin = User::factory()->admin()->create();
    $gateway = PaymentGateway::query()->create([
        'code' => 'stripe',
        'name' => 'Stripe',
        'is_active' => false,
        'supported_currencies' => ['USD'],
        'settings' => null,
    ]);
    $event = WebhookEvent::query()->create([
        'gateway_id' => $gateway->getKey(),
        'event_id' => 'evt_admin_safe',
        'event_type' => 'checkout.session.completed',
        'payload' => [
            'payment_reference' => 'cs_test_admin_safe',
            'currency' => 'USD',
            'raw_secret' => 'never-render-this',
            'metadata' => ['order_id' => '01J00000000000000000000000', 'token' => 'never-render-this-either'],
        ],
        'status' => WebhookEventStatus::Failed,
        'attempts' => 2,
        'last_error' => 'Normalized mismatch.',
    ]);

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.gateways.webhooks'))
        ->assertOk()
        ->assertSee('اكتملت جلسة الدفع')
        ->assertSee('checkout.session.completed')
        ->assertSee('تكرار ×2');

    WebhookEvent::query()->create([
        'gateway_id' => $gateway->getKey(),
        'event_id' => 'evt_admin_unknown_type',
        'event_type' => 'charge.future_event',
        'payload' => [],
        'status' => WebhookEventStatus::Pending,
    ]);

    $this->get(route('dashboard.gateways.webhooks'))
        ->assertOk()
        ->assertSee('نوع حدث آخر')
        ->assertSee('charge.future_event');

    $this->get(route('dashboard.gateways.webhooks.show', $event))
        ->assertOk()
        ->assertSee('cs_test_admin_safe')
        ->assertSee('Normalized mismatch.')
        ->assertDontSee('never-render-this');

    $this->actingAs(User::factory()->create(), 'admin')
        ->get(route('dashboard.gateways.webhooks.show', $event))
        ->assertForbidden();
});
