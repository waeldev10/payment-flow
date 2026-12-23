<?php

use App\Enums\UserRole;
use App\Livewire\Auth\Login as StorefrontLogin;
use App\Livewire\Auth\Register;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

it('logs a customer in on the web guard only', function () {
    $customer = User::factory()->create(['password' => 'secret-password']);

    Livewire::test(StorefrontLogin::class)
        ->set('email', $customer->email)
        ->set('password', 'secret-password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('profile.show'));

    $this->assertAuthenticatedAs($customer, 'web');
    $this->assertGuest('admin');
});

it('keeps storefront login on a storefront destination when the intended URL belongs to the dashboard', function () {
    $customer = User::factory()->create(['password' => 'secret-password']);
    session()->put('url.intended', route('dashboard.users.index'));

    Livewire::test(StorefrontLogin::class)
        ->set('email', $customer->email)
        ->set('password', 'secret-password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('profile.show'));

    $this->assertAuthenticatedAs($customer, 'web');
    $this->assertGuest('admin');
});

it('preserves the existing dashboard administrator while a storefront customer logs in', function () {
    $customer = User::factory()->create(['password' => 'secret-password']);
    $admin = User::factory()->admin()->create();

    Auth::guard('admin')->login($admin);

    Livewire::test(StorefrontLogin::class)
        ->set('email', $customer->email)
        ->set('password', 'secret-password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('profile.show'));

    $this->assertAuthenticatedAs($customer, 'web');
    $this->assertAuthenticatedAs($admin, 'admin');
});

it('logs an administrator in on the web guard only', function () {
    $admin = User::factory()->admin()->create(['password' => 'secret-password']);

    Livewire::test(StorefrontLogin::class)
        ->set('email', $admin->email)
        ->set('password', 'secret-password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('profile.show'));

    $this->assertAuthenticatedAs($admin, 'web');
    $this->assertGuest('admin');
});

it('registers a customer and authenticates only on the web guard', function () {
    Livewire::test(Register::class)
        ->set('name', 'New Customer')
        ->set('email', 'new-customer@example.com')
        ->set('password', 'password123')
        ->set('password_confirmation', 'password123')
        ->call('register')
        ->assertHasNoErrors()
        ->assertRedirect(route('profile.show'));

    $user = User::where('email', 'new-customer@example.com')->sole();

    expect($user->role)->toBe(UserRole::Customer)
        ->and(Hash::check('password123', $user->password))->toBeTrue();

    $this->assertAuthenticatedAs($user, 'web');
    $this->assertGuest('admin');
});

it('keeps storefront registration on a storefront destination when the intended URL belongs to the dashboard', function () {
    $admin = User::factory()->admin()->create();
    Auth::guard('admin')->login($admin);
    session()->put('url.intended', route('dashboard.users.index'));

    Livewire::test(Register::class)
        ->set('name', 'New Customer')
        ->set('email', 'another-customer@example.com')
        ->set('password', 'password123')
        ->set('password_confirmation', 'password123')
        ->call('register')
        ->assertHasNoErrors()
        ->assertRedirect(route('profile.show'));

    $this->assertAuthenticatedAs(User::where('email', 'another-customer@example.com')->sole(), 'web');
    $this->assertAuthenticatedAs($admin, 'admin');
});

it('does not send an authenticated storefront user to an intended dashboard URL from the login page', function () {
    $customer = User::factory()->create();
    session()->put('url.intended', route('dashboard.users.index'));

    $this->actingAs($customer, 'web')
        ->get(route('login'))
        ->assertRedirect(route('profile.show'));

    $this->assertAuthenticatedAs($customer, 'web');
    $this->assertGuest('admin');
});

it('redirects authenticated storefront users away from the login page', function () {
    $customer = User::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($customer, 'web')
        ->get(route('login'))
        ->assertRedirect(route('profile.show'));

    $this->actingAs($admin, 'web')
        ->get(route('login'))
        ->assertRedirect(route('profile.show'));
});

it('synchronizes a storefront administrator into the dashboard when entering it', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'web')
        ->get(route('dashboard.index'))
        ->assertOk();

    $this->assertAuthenticatedAs($admin, 'web');
    $this->assertAuthenticatedAs($admin, 'admin');
});

it('shows the dashboard access link only to administrators on storefront pages', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create();
    $dashboardLoginUrl = route('admin.login');

    $this->actingAs($admin, 'web')
        ->get(route('profile.show'))
        ->assertOk()
        ->assertSee($dashboardLoginUrl, false)
        ->assertSee('فتح لوحة التحكم');

    $this->actingAs($admin, 'web')
        ->get(route('home'))
        ->assertOk()
        ->assertSee($dashboardLoginUrl, false)
        ->assertSee('لوحة التحكم');

    $this->actingAs($customer, 'web')
        ->get(route('profile.show'))
        ->assertOk()
        ->assertDontSee($dashboardLoginUrl, false);

    $this->actingAs($customer, 'web')
        ->get(route('home'))
        ->assertOk()
        ->assertDontSee($dashboardLoginUrl, false);
});

it('places the dashboard link inside the account dropdown only', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create();
    $dashboardLoginUrl = route('admin.login');

    $adminHtml = $this->actingAs($admin, 'web')
        ->get(route('home'))
        ->assertOk()
        ->getContent();

    $dom = new DOMDocument;
    @$dom->loadHTML($adminHtml);
    $xpath = new DOMXPath($dom);

    expect($xpath->query('//nav//a[@href="'.$dashboardLoginUrl.'"]')->length)->toBe(0)
        ->and($xpath->query('//*[@role="menu"]//a[@href="'.$dashboardLoginUrl.'"]')->length)->toBe(1);

    $customerHtml = $this->actingAs($customer, 'web')
        ->get(route('home'))
        ->assertOk()
        ->getContent();

    $dom = new DOMDocument;
    @$dom->loadHTML($customerHtml);
    $xpath = new DOMXPath($dom);

    expect($xpath->query('//*[@href="'.$dashboardLoginUrl.'"]')->length)->toBe(0);
});

it('does not treat an admin guard session as a storefront session', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'admin')
        ->get(route('profile.show'))
        ->assertRedirect(route('login'));

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertGuest('web');
});

it('logs out only the web guard and preserves the admin session authenticated', function () {
    $customer = User::factory()->create();
    $admin = User::factory()->admin()->create();

    Auth::guard('web')->login($customer);
    Auth::guard('admin')->login($admin);

    $this->post(route('logout'))
        ->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertGuest('web');
});
