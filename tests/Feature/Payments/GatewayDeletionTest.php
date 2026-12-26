<?php

use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\WebhookEventStatus;
use App\Livewire\Dashboard\Gateways\Index as GatewayIndex;
use App\Livewire\Dashboard\Gateways\Toggle as GatewayToggle;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Dashboard\Payments\DeletePaymentGatewayService;
use App\Services\Dashboard\Payments\ForceDeletePaymentGatewayService;
use App\Services\Dashboard\Payments\ListPaymentGatewaysService;
use App\Services\Dashboard\Payments\RestorePaymentGatewayService;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\OrderTestHelpers;

it('soft deletes unused gateways from the dashboard and marks them inactive', function () {
    $admin = User::factory()->admin()->create();
    $gateway = PaymentGateway::query()->create([
        'code' => 'unused-gateway',
        'name' => 'Unused Gateway',
        'is_active' => true,
        'supported_currencies' => ['USD'],
        'settings' => null,
    ]);

    Livewire::actingAs($admin, 'admin')
        ->test(GatewayToggle::class, [
            'gatewayId' => $gateway->id,
            'isActive' => true,
            'gatewayName' => $gateway->name,
            'canDelete' => true,
        ])
        ->assertSee('حذف')
        ->call('deleteGateway')
        ->assertDispatched('toast')
        ->assertDispatched('gateway-changed');

    $trashed = PaymentGateway::withTrashed()->findOrFail($gateway->id);

    expect($trashed->trashed())->toBeTrue()
        ->and($trashed->is_active)->toBeFalse();
});

it('blocks gateway deletion and permanent deletion when attempts or webhook events exist including trashed rows', function () {
    $admin = User::factory()->admin()->create();
    $order = Order::factory()->create();
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Failed, PaymentAttemptStatus::Failed);
    $gateway = $records['gateway'];
    $gateway->update(['is_active' => true]);

    expect(app(DeletePaymentGatewayService::class)->canDelete($gateway))->toBeFalse()
        ->and(fn () => app(DeletePaymentGatewayService::class)->handle($gateway, $admin))
        ->toThrow(ValidationException::class);

    $records['attempt']->delete();

    expect(app(DeletePaymentGatewayService::class)->canDelete($gateway))->toBeFalse();

    $eventGateway = PaymentGateway::query()->create([
        'code' => 'webhook-only-gateway',
        'name' => 'Webhook Only Gateway',
        'is_active' => false,
        'supported_currencies' => ['USD'],
        'settings' => null,
    ]);
    $event = WebhookEvent::query()->create([
        'gateway_id' => $eventGateway->getKey(),
        'event_id' => 'evt_gateway_delete_history',
        'event_type' => 'checkout.session.completed',
        'payload' => [],
        'status' => WebhookEventStatus::Pending,
    ]);

    expect(app(DeletePaymentGatewayService::class)->canDelete($eventGateway))->toBeFalse();

    $eventGateway->delete();

    expect(fn () => app(ForceDeletePaymentGatewayService::class)->handle($eventGateway, $admin))
        ->toThrow(ValidationException::class)
        ->and(PaymentGateway::withTrashed()->whereKey($eventGateway->id)->exists())->toBeTrue();

    $gateway->delete();

    expect(fn () => app(ForceDeletePaymentGatewayService::class)->handle($gateway, $admin))
        ->toThrow(ValidationException::class)
        ->and(PaymentGateway::withTrashed()->whereKey($gateway->id)->exists())->toBeTrue()
        ->and(WebhookEvent::query()->whereKey($event->id)->exists())->toBeTrue();
});

it('restores gateways inactive and permanently deletes only unused trashed gateways', function () {
    $admin = User::factory()->admin()->create();
    $gateway = PaymentGateway::query()->create([
        'code' => 'restore-delete-gateway',
        'name' => 'Restore Delete Gateway',
        'is_active' => true,
        'supported_currencies' => ['USD'],
        'settings' => null,
    ]);

    app(DeletePaymentGatewayService::class)->handle($gateway, $admin);

    $trashed = PaymentGateway::withTrashed()->findOrFail($gateway->id);
    app(RestorePaymentGatewayService::class)->handle($trashed, $admin);

    expect(PaymentGateway::query()->find($gateway->id)->is_active)->toBeFalse();

    app(DeletePaymentGatewayService::class)->handle(PaymentGateway::query()->findOrFail($gateway->id), $admin);
    app(ForceDeletePaymentGatewayService::class)->handle(PaymentGateway::withTrashed()->findOrFail($gateway->id), $admin);

    expect(PaymentGateway::withTrashed()->whereKey($gateway->id)->exists())->toBeFalse();
});

it('reports safe gateway deletion eligibility using counts that include trashed financial records', function () {
    $order = Order::factory()->create();
    $records = OrderTestHelpers::attachPaymentAttempt($order, PaymentStatus::Failed, PaymentAttemptStatus::Failed);
    $gateway = $records['gateway'];
    $records['attempt']->delete();

    $unused = PaymentGateway::query()->create([
        'code' => 'eligible-gateway',
        'name' => 'Eligible Gateway',
        'is_active' => false,
        'supported_currencies' => ['USD'],
        'settings' => null,
    ]);

    $summaries = app(ListPaymentGatewaysService::class)->handle()['gateways']->getCollection()->keyBy(
        fn ($summary) => $summary->gateway->code,
    );

    expect($summaries->get('eligible-gateway')->canDelete)->toBeTrue()
        ->and($summaries->get($gateway->code)->canDelete)->toBeFalse();

    Livewire::actingAs(User::factory()->admin()->create(), 'admin')
        ->test(GatewayIndex::class)
        ->assertSee('Eligible Gateway')
        ->assertSee('حذف');
});
