<?php

use App\Livewire\Dashboard\Auth\Login as AdminLogin;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

it('clears a stale dashboard session and shows the admin login page without redirect loops', function () {
    $adminA = User::factory()->admin()->create([
        'name' => 'Admin A',
        'email' => 'admin-a@example.com',
    ]);
    $adminB = User::factory()->admin()->create([
        'name' => 'Admin B',
        'email' => 'admin-b@example.com',
    ]);

    Auth::guard('admin')->login($adminA);
    Auth::guard('web')->login($adminB);

    $this->get(route('admin.login'))
        ->assertOk()
        ->assertDontSee($adminA->name)
        ->assertDontSee($adminA->email);

    $this->assertGuest('admin');
    $this->assertAuthenticatedAs($adminB, 'web');

    $this->get(route('admin.login'))
        ->assertOk()
        ->assertDontSee($adminA->email);

    $this->assertGuest('admin');
    $this->assertAuthenticatedAs($adminB, 'web');
});

it('allows direct admin login when the storefront guard is a guest and persists the session', function () {
    $admin = User::factory()->admin()->create(['password' => 'secret-password']);

    $this->assertGuest('web');

    Livewire::test(AdminLogin::class)
        ->set('email', $admin->email)
        ->set('password', 'secret-password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.index'));

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertGuest('web');

    $this->get(route('dashboard.index'))->assertOk();

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertGuest('web');
});

it('rejects a storefront user from another administrator dashboard session across requests', function () {
    $adminA = User::factory()->admin()->create([
        'name' => 'Admin A',
        'email' => 'admin-a@example.com',
    ]);
    $adminB = User::factory()->admin()->create([
        'name' => 'Admin B',
        'email' => 'admin-b@example.com',
    ]);

    Auth::guard('admin')->login($adminA);
    Auth::guard('web')->login($adminB);

    $this->get(route('dashboard.index'))
        ->assertRedirect(route('admin.login'));

    $this->assertGuest('admin');
    $this->assertAuthenticatedAs($adminB, 'web');

    $this->get(route('admin.login'))
        ->assertOk()
        ->assertDontSee($adminA->name)
        ->assertDontSee($adminA->email);

    $this->assertGuest('admin');
    $this->assertAuthenticatedAs($adminB, 'web');

    $this->get(route('dashboard.index'))
        ->assertRedirect(route('admin.login'));

    $this->assertGuest('admin');
    $this->assertAuthenticatedAs($adminB, 'web');

    $this->get(route('profile.show'))
        ->assertOk()
        ->assertSee($adminB->name);
});

it('allows the storefront administrator to authenticate independently and access their own dashboard', function () {
    $adminA = User::factory()->admin()->create(['name' => 'Admin A']);
    $adminB = User::factory()->admin()->create([
        'name' => 'Admin B',
        'password' => 'secret-password',
    ]);

    Auth::guard('admin')->login($adminA);
    Auth::guard('web')->login($adminB);

    $this->get(route('dashboard.index'))
        ->assertRedirect(route('admin.login'));

    $this->get(route('admin.login'))->assertOk();

    Livewire::test(AdminLogin::class)
        ->set('email', $adminB->email)
        ->set('password', 'secret-password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.index'));

    $this->assertAuthenticatedAs($adminB, 'admin');
    $this->assertAuthenticatedAs($adminB, 'web');

    $response = $this->get(route('dashboard.index'));

    $response->assertOk();
    $this->assertAuthenticatedAs($adminB, 'admin');
    $this->assertAuthenticatedAs($adminB, 'web');
});

it('rejects a mismatched dashboard login when a storefront user is authenticated', function () {
    $adminA = User::factory()->admin()->create(['password' => 'secret-password']);
    $adminB = User::factory()->admin()->create(['password' => 'secret-password']);

    Auth::guard('web')->login($adminB);

    Livewire::test(AdminLogin::class)
        ->set('email', $adminA->email)
        ->set('password', 'secret-password')
        ->call('login')
        ->assertHasErrors(['email' => __('auth.dashboard_identity_mismatch')]);

    $this->assertGuest('admin');
    $this->assertAuthenticatedAs($adminB, 'web');
});

it('allows dashboard access when both guards authenticate the same administrator', function () {
    $admin = User::factory()->admin()->create();

    Auth::guard('web')->login($admin);
    Auth::guard('admin')->login($admin);

    $this->get(route('dashboard.index'))->assertOk();

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertAuthenticatedAs($admin, 'web');
});

it('keeps direct admin login working when the storefront guard is a guest', function () {
    $admin = User::factory()->admin()->create();

    Auth::guard('admin')->login($admin);

    $this->assertGuest('web');

    $this->get(route('dashboard.index'))->assertOk();
    $this->get(route('admin.login'))->assertRedirect(route('dashboard.index'));
});

it('prevents a storefront customer from accessing the dashboard', function () {
    $customer = User::factory()->create();

    Auth::guard('web')->login($customer);

    $this->get(route('dashboard.index'))
        ->assertRedirect(route('admin.login'));

    $this->assertGuest('admin');
    $this->assertAuthenticatedAs($customer, 'web');
});

it('enforces identity isolation on Livewire dashboard requests', function () {
    $adminA = User::factory()->admin()->create();
    $adminB = User::factory()->admin()->create();

    Auth::guard('admin')->login($adminA);

    $page = $this->get(route('dashboard.users.index'));
    $page->assertOk();

    preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);

    expect($matches[1])->not->toBeEmpty();

    $snapshot = html_entity_decode($matches[1][0], ENT_QUOTES | ENT_HTML5, 'UTF-8');

    Auth::guard('web')->login($adminB);

    $this->withHeaders(['X-Livewire' => 'true'])
        ->postJson(route('default-livewire.update'), [
            'components' => [
                [
                    'snapshot' => $snapshot,
                    'updates' => [],
                    'calls' => [],
                ],
            ],
        ])
        ->assertRedirect(route('admin.login'));

    $this->assertGuest('admin');
    $this->assertAuthenticatedAs($adminB, 'web');
});

it('allows Livewire dashboard requests when both guards authenticate the same administrator', function () {
    $admin = User::factory()->admin()->create();

    Auth::guard('web')->login($admin);
    Auth::guard('admin')->login($admin);

    $page = $this->get(route('dashboard.users.index'));
    $page->assertOk();

    preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);

    expect($matches[1])->not->toBeEmpty();

    $snapshot = html_entity_decode($matches[1][0], ENT_QUOTES | ENT_HTML5, 'UTF-8');

    $this->withHeaders(['X-Livewire' => 'true'])
        ->postJson(route('default-livewire.update'), [
            'components' => [
                [
                    'snapshot' => $snapshot,
                    'updates' => [],
                    'calls' => [],
                ],
            ],
        ])
        ->assertOk();

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertAuthenticatedAs($admin, 'web');
});
