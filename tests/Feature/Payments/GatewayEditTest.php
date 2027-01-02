<?php

use App\Livewire\Dashboard\Gateways\Edit;
use App\Models\PaymentGateway;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

it('edits only payment gateway name and currencies without exposing secrets or stable fields', function () {
    config(['services.stripe.secret' => 'sk_test_never_render_secret', 'services.stripe.webhook_secret' => 'whsec_never_render_secret']);
    $gateway = PaymentGateway::query()->create([
        'code' => 'stripe',
        'name' => 'Stripe',
        'is_active' => true,
        'supported_currencies' => ['USD'],
        'settings' => ['private_note' => 'never-edit-settings'],
    ]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.gateways.edit', $gateway))
        ->assertOk()
        ->assertSee('Stripe')
        ->assertSee('stripe')
        ->assertSee('USD')
        ->assertSee('SAR')
        ->assertSee('ui-checkbox h-4 w-4 rounded border border-input bg-surface', false)
        ->assertDontSee('never-edit-settings')
        ->assertDontSee('sk_test_never_render_secret')
        ->assertDontSee('whsec_never_render_secret');

    $this->actingAs(User::factory()->create(), 'admin')
        ->get(route('dashboard.gateways.edit', $gateway))
        ->assertForbidden();

    Livewire::actingAs($admin, 'admin')
        ->test(Edit::class, ['gateway' => $gateway])
        ->assertSet('name', 'Stripe')
        ->assertSet('supported_currencies', ['USD'])
        ->set('name', '  Stripe Updated  ')
        ->set('supported_currencies', ['USD', 'SAR'])
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.gateways.index'));

    $gateway->refresh();

    expect($gateway->name)->toBe('Stripe Updated')
        ->and($gateway->supported_currencies)->toBe(['USD', 'SAR'])
        ->and($gateway->code)->toBe('stripe')
        ->and($gateway->is_active)->toBeTrue()
        ->and($gateway->settings)->toBe(['private_note' => 'never-edit-settings']);

    $this->get(route('dashboard.gateways.index'))
        ->assertOk()
        ->assertSee(route('dashboard.gateways.edit', $gateway), false)
        ->assertSee('تعديل')
        ->assertDontSee('حذف البوابة');

    expect(Route::has('dashboard.gateways.destroy'))->toBeFalse()
        ->and(Route::has('dashboard.gateways.restore'))->toBeFalse()
        ->and(Route::has('dashboard.gateways.force-delete'))->toBeFalse();
});

it('validates gateway name and supported currencies and rejects non-admin edits', function () {
    $gateway = PaymentGateway::query()->create([
        'code' => 'stripe',
        'name' => 'Stripe',
        'is_active' => false,
        'supported_currencies' => ['USD'],
        'settings' => null,
    ]);
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin, 'admin')
        ->test(Edit::class, ['gateway' => $gateway])
        ->set('name', '   ')
        ->set('supported_currencies', [])
        ->call('save')
        ->assertHasErrors(['name', 'supported_currencies']);

    Livewire::actingAs($admin, 'admin')
        ->test(Edit::class, ['gateway' => $gateway])
        ->set('name', 'Stripe')
        ->set('supported_currencies', ['EUR'])
        ->call('save')
        ->assertHasErrors(['supported_currencies.0']);

    $gateway->refresh();

    expect($gateway->name)->toBe('Stripe')
        ->and($gateway->supported_currencies)->toBe(['USD'])
        ->and($gateway->is_active)->toBeFalse();

    Livewire::actingAs(User::factory()->create(), 'admin')
        ->test(Edit::class, ['gateway' => $gateway])
        ->assertForbidden();
});
