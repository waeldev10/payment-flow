<?php

use App\Livewire\Dashboard\Auth\Login as AdminLogin;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

it('synchronizes a storefront administrator into a guest dashboard session without showing the login form', function () {
    $admin = User::factory()->admin()->create([
        'name' => 'Storefront Admin',
        'email' => 'storefront-admin@example.com',
    ]);

    Auth::guard('web')->login($admin);

    $this->assertGuest('admin');

    $this->get(route('dashboard.profile.show'))
        ->assertOk()
        ->assertSee($admin->name)
        ->assertSee($admin->email);

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertAuthenticatedAs($admin, 'web');
});

it('synchronizes the storefront administrator over a different dashboard administrator', function () {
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

    $this->get(route('dashboard.profile.show'))
        ->assertOk()
        ->assertSee($adminB->name)
        ->assertSee($adminB->email)
        ->assertDontSee($adminA->name)
        ->assertDontSee($adminA->email);

    $this->assertAuthenticatedAs($adminB, 'admin');
    $this->assertAuthenticatedAs($adminB, 'web');
});

it('synchronizes a storefront administrator visiting the admin login page and redirects to the dashboard', function () {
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
        ->assertRedirect(route('dashboard.index'));

    $this->assertAuthenticatedAs($adminB, 'admin');
    $this->assertAuthenticatedAs($adminB, 'web');
});

it('preserves the intended dashboard destination when a storefront administrator reaches the admin login redirect', function () {
    $admin = User::factory()->admin()->create();

    $this->get(route('dashboard.users.index'))
        ->assertRedirect(route('admin.login'));

    Auth::guard('web')->login($admin);

    $this->get(route('admin.login'))
        ->assertRedirect(route('dashboard.users.index'));

    $this->get(route('dashboard.users.index'))
        ->assertOk();

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertAuthenticatedAs($admin, 'web');
});

it('returns an authenticated admin to their last dashboard page without syncing or changing the storefront guard', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create();

    Auth::guard('admin')->login($admin);
    Auth::guard('web')->login($customer);

    $this->get(route('dashboard.users.index'))->assertOk();
    $this->get(route('admin.login'))
        ->assertRedirect(route('dashboard.users.index'));

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertAuthenticatedAs($customer, 'web');
});

it('does not use a different admin account previous dashboard page', function () {
    $adminA = User::factory()->admin()->create();
    $adminB = User::factory()->admin()->create();

    Auth::guard('admin')->login($adminA);
    $this->get(route('dashboard.users.index'))->assertOk();
    Auth::guard('admin')->logout();

    Auth::guard('admin')->login($adminB);

    $this->get(route('admin.login'))
        ->assertRedirect(route('dashboard.index'));

    $this->assertAuthenticatedAs($adminB, 'admin');
    $this->assertGuest('web');
});

it('uses the remembered dashboard page after successful admin credential login', function () {
    $admin = User::factory()->admin()->create(['password' => 'secret-password']);
    Auth::guard('admin')->login($admin);
    $this->get(route('dashboard.users.index'))->assertOk();
    Auth::guard('admin')->logout();

    Livewire::test(AdminLogin::class)
        ->set('email', $admin->email)
        ->set('password', 'secret-password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.users.index'));

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertGuest('web');
});

it('authenticates exactly the submitted admin credentials from the dashboard login component when the storefront guard is a guest', function () {
    $admin = User::factory()->admin()->create(['password' => 'secret-password']);

    Livewire::test(AdminLogin::class)
        ->set('email', $admin->email)
        ->set('password', 'secret-password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.index'));

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertGuest('web');

    $this->get(route('dashboard.profile.show'))
        ->assertOk()
        ->assertSee($admin->name);

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertGuest('web');
});

it('keeps dashboard login on a dashboard destination when the intended URL belongs to the storefront', function () {
    $admin = User::factory()->admin()->create(['password' => 'secret-password']);
    $this->withSession(['url.intended' => route('notifications.index')]);

    Livewire::test(AdminLogin::class)
        ->set('email', $admin->email)
        ->set('password', 'secret-password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.index'));

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertGuest('web');
});

it('allows dashboard credential login for a storefront customer without comparing or synchronizing the customer', function () {
    $customer = User::factory()->create();
    $admin = User::factory()->admin()->create(['password' => 'secret-password']);

    Auth::guard('web')->login($customer);

    Livewire::test(AdminLogin::class)
        ->set('email', $admin->email)
        ->set('password', 'secret-password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.index'));

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertAuthenticatedAs($customer, 'web');
});

it('allows explicit dashboard credentials after a storefront administrator has logged out of the dashboard', function () {
    $storefrontAdmin = User::factory()->admin()->create();
    $dashboardAdmin = User::factory()->admin()->create(['password' => 'secret-password']);

    Auth::guard('web')->login($storefrontAdmin);
    $this->withSession(['dashboard_logout_marker' => true]);

    Livewire::test(AdminLogin::class)
        ->set('email', $dashboardAdmin->email)
        ->set('password', 'secret-password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.index'));

    $this->assertAuthenticatedAs($dashboardAdmin, 'admin');
    $this->assertAuthenticatedAs($storefrontAdmin, 'web');
    expect(session()->has('dashboard_logout_marker'))->toBeFalse();
});

it('synchronizes a storefront administrator on the dashboard login mount when no logout marker exists', function () {
    $admin = User::factory()->admin()->create();

    Auth::guard('web')->login($admin);

    Livewire::test(AdminLogin::class)
        ->assertRedirect(route('dashboard.index'));

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertAuthenticatedAs($admin, 'web');
});

it('rejects a storefront customer attempting dashboard login with non-admin credentials while preserving the storefront session', function () {
    $customer = User::factory()->create(['password' => 'secret-password']);

    Auth::guard('web')->login($customer);

    Livewire::test(AdminLogin::class)
        ->set('email', $customer->email)
        ->set('password', 'secret-password')
        ->call('login')
        ->assertHasErrors(['email' => __('auth.admin_only')]);

    $this->assertGuest('admin');
    $this->assertAuthenticatedAs($customer, 'web');
});

it('shows validation errors for invalid dashboard credentials while a storefront customer remains authenticated', function () {
    $customer = User::factory()->create();
    $admin = User::factory()->admin()->create(['password' => 'secret-password']);

    Auth::guard('web')->login($customer);

    Livewire::test(AdminLogin::class)
        ->set('email', $admin->email)
        ->set('password', 'wrong-password')
        ->call('login')
        ->assertHasErrors(['email' => __('auth.failed')])
        ->assertDispatched('toast');

    $this->assertGuest('admin');
    $this->assertAuthenticatedAs($customer, 'web');
});

it('leaves an existing dashboard administrator session untouched for a storefront customer', function () {
    $admin = User::factory()->admin()->create([
        'name' => 'Dashboard Admin',
        'email' => 'dashboard-admin@example.com',
    ]);
    $customer = User::factory()->create();

    Auth::guard('admin')->login($admin);
    Auth::guard('web')->login($customer);

    $this->get(route('dashboard.profile.show'))
        ->assertOk()
        ->assertSee($admin->name)
        ->assertSee($admin->email);

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertAuthenticatedAs($customer, 'web');

    $this->get(route('admin.login'))
        ->assertRedirect(route('dashboard.profile.show'));

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertAuthenticatedAs($customer, 'web');
});

it('keeps a storefront customer without an admin session out of the dashboard and shows the admin login form', function () {
    $customer = User::factory()->create();

    Auth::guard('web')->login($customer);

    $this->get(route('dashboard.index'))
        ->assertRedirect(route('admin.login'));

    $this->assertGuest('admin');
    $this->assertAuthenticatedAs($customer, 'web');

    $this->get(route('admin.login'))
        ->assertOk()
        ->assertSeeLivewire(AdminLogin::class);

    $this->assertGuest('admin');
    $this->assertAuthenticatedAs($customer, 'web');
});

it('synchronizes the storefront administrator from the dashboard login component instead of authenticating another admin', function () {
    $admin = User::factory()->admin()->create();

    Auth::guard('web')->login($admin);

    Livewire::test(AdminLogin::class)
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.index'));

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertAuthenticatedAs($admin, 'web');
});

it('keeps the admin guard authenticated when the storefront user logs out', function () {
    $admin = User::factory()->admin()->create();
    $storefrontUser = User::factory()->create();

    Auth::guard('admin')->login($admin);
    Auth::guard('web')->login($storefrontUser);

    $this->post(route('logout'))
        ->assertRedirect(route('home'));

    $this->assertGuest('web');
    $this->assertAuthenticatedAs($admin, 'admin');

    $this->get(route('dashboard.index'))->assertOk();

    $this->assertAuthenticatedAs($admin, 'admin');
});

it('dashboard logout clears the admin guard and preserves the storefront session', function () {
    $admin = User::factory()->admin()->create();

    Auth::guard('web')->login($admin);
    Auth::guard('admin')->login($admin);

    $this->post(route('admin.logout'))
        ->assertRedirect(route('admin.login'));

    $this->assertGuest('admin');
    $this->assertAuthenticatedAs($admin, 'web');

    $this->get(route('admin.login'))
        ->assertOk()
        ->assertSeeLivewire(AdminLogin::class);

    $this->assertGuest('admin');
    $this->assertAuthenticatedAs($admin, 'web');
});

it('synchronizes the dashboard guard on persistent Livewire dashboard requests', function () {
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
        ->assertOk();

    $this->assertAuthenticatedAs($adminB, 'admin');
    $this->assertAuthenticatedAs($adminB, 'web');
});

it('redirects unauthenticated persistent Livewire dashboard requests to the admin login', function () {
    $admin = User::factory()->admin()->create();

    Auth::guard('admin')->login($admin);

    $page = $this->get(route('dashboard.users.index'));
    $page->assertOk();

    preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);

    expect($matches[1])->not->toBeEmpty();

    $snapshot = html_entity_decode($matches[1][0], ENT_QUOTES | ENT_HTML5, 'UTF-8');

    Auth::guard('admin')->logout();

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
});
