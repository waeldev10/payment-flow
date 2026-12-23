<?php

use App\Livewire\Dashboard\Auth\Login;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

it('shows the admin login page to guests', function () {
    expect(app()->getLocale())->toBe('ar');

    $this->get(route('admin.login'))
        ->assertOk()
        ->assertSee('دخول لوحة التحكم')
        ->assertDontSee('نسيت كلمة المرور؟')
        ->assertSeeLivewire(Login::class);
});

it('logs in an admin with valid credentials', function () {
    $admin = User::factory()->admin()->create(['password' => 'secret-password']);

    Livewire::test(Login::class)
        ->set('email', '  '.strtoupper($admin->email).'  ')
        ->set('password', 'secret-password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.index'));

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertGuest('web');

    expect(session('toast'))->toMatchArray([
        'type' => 'success',
        'title' => 'مرحبا بعودتك',
        'message' => 'تم تسجيل الدخول بنجاح.',
    ]);
});

it('remembers an admin when requested', function () {
    $admin = User::factory()->admin()->create(['password' => 'secret-password']);

    Livewire::test(Login::class)
        ->set('email', $admin->email)
        ->set('password', 'secret-password')
        ->set('remember', true)
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.index'));

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertGuest('web');

    $queuedCookies = app('cookie')->getQueuedCookies();
    $recallerName = Auth::guard('admin')->getRecallerName();

    expect(collect($queuedCookies)->contains(
        fn ($cookie): bool => $cookie->getName() === $recallerName,
    ))->toBeTrue();
});

it('rejects non-admin credentials', function () {
    $customer = User::factory()->create(['password' => 'secret-password']);

    Livewire::test(Login::class)
        ->set('email', $customer->email)
        ->set('password', 'secret-password')
        ->call('login')
        ->assertHasErrors(['email' => 'هذا الحساب لا يملك صلاحية الدخول إلى لوحة التحكم.'])
        ->assertDispatched('toast');

    $this->assertGuest('admin');
    $this->assertGuest('web');
});

it('rejects invalid credentials', function () {
    $admin = User::factory()->admin()->create(['password' => 'secret-password']);

    Livewire::test(Login::class)
        ->set('email', $admin->email)
        ->set('password', 'wrong-password')
        ->call('login')
        ->assertHasErrors(['email' => 'بيانات الدخول غير صحيحة.'])
        ->assertDispatched('toast');

    $this->assertGuest('admin');
    $this->assertGuest('web');
});

it('validates login input', function () {
    Livewire::test(Login::class)
        ->set('email', 'not-an-email')
        ->set('password', '')
        ->call('login')
        ->assertHasErrors(['email', 'password']);

    $this->assertGuest('admin');
    $this->assertGuest('web');
});

it('throttles repeated failed login attempts', function () {
    $admin = User::factory()->admin()->create(['password' => 'secret-password']);

    foreach (range(1, 5) as $attempt) {
        Livewire::test(Login::class)
            ->set('email', $admin->email)
            ->set('password', 'wrong-password')
            ->call('login')
            ->assertHasErrors('email');
    }

    $component = Livewire::test(Login::class)
        ->set('email', $admin->email)
        ->set('password', 'secret-password')
        ->call('login')
        ->assertHasErrors('email')
        ->assertDispatched('toast');

    expect($component->errors()->first('email'))->toContain('عدد محاولات تسجيل الدخول كبير');
    $this->assertGuest('admin');
    $this->assertGuest('web');
});

it('normalizes the email when throttling', function () {
    $admin = User::factory()->admin()->create(['password' => 'secret-password']);

    foreach (range(1, 5) as $attempt) {
        Livewire::test(Login::class)
            ->set('email', '  '.strtoupper($admin->email).'  ')
            ->set('password', 'wrong-password')
            ->call('login')
            ->assertHasErrors('email');
    }

    $component = Livewire::test(Login::class)
        ->set('email', $admin->email)
        ->set('password', 'wrong-password')
        ->call('login')
        ->assertHasErrors('email');

    expect($component->errors()->first('email'))->toContain('عدد محاولات تسجيل الدخول كبير');
});

it('clears the email limiter after a successful login', function () {
    $admin = User::factory()->admin()->create(['password' => 'secret-password']);

    foreach (range(1, 4) as $attempt) {
        Livewire::test(Login::class)
            ->set('email', $admin->email)
            ->set('password', 'wrong-password')
            ->call('login')
            ->assertHasErrors('email');
    }

    Livewire::test(Login::class)
        ->set('email', $admin->email)
        ->set('password', 'secret-password')
        ->call('login')
        ->assertHasNoErrors();

    Auth::guard('admin')->logout();

    $component = Livewire::test(Login::class)
        ->set('email', $admin->email)
        ->set('password', 'wrong-password')
        ->call('login')
        ->assertHasErrors('email');

    expect($component->errors()->first('email'))->toBe('بيانات الدخول غير صحيحة.');
});

it('respects configured login throttle limits', function () {
    config()->set('auth.login_throttle.email_ip_attempts', 2);

    $admin = User::factory()->admin()->create(['password' => 'secret-password']);

    foreach (range(1, 2) as $attempt) {
        Livewire::test(Login::class)
            ->set('email', $admin->email)
            ->set('password', 'wrong-password')
            ->call('login')
            ->assertHasErrors('email');
    }

    $component = Livewire::test(Login::class)
        ->set('email', $admin->email)
        ->set('password', 'secret-password')
        ->call('login')
        ->assertHasErrors('email');

    expect($component->errors()->first('email'))->toContain('عدد محاولات تسجيل الدخول كبير');
    $this->assertGuest('admin');
    $this->assertGuest('web');
});

it('throttles login attempts by ip across different emails', function () {
    config()->set('auth.login_throttle.ip_attempts', 2);

    $admin = User::factory()->admin()->create(['password' => 'secret-password']);

    foreach (['first@example.com', 'second@example.com'] as $email) {
        Livewire::test(Login::class)
            ->set('email', $email)
            ->set('password', 'wrong-password')
            ->call('login')
            ->assertHasErrors('email');
    }

    $component = Livewire::test(Login::class)
        ->set('email', $admin->email)
        ->set('password', 'secret-password')
        ->call('login')
        ->assertHasErrors('email');

    expect($component->errors()->first('email'))->toContain('عدد محاولات تسجيل الدخول كبير');
    $this->assertGuest('admin');
    $this->assertGuest('web');
});

it('logs out an authenticated admin with a POST request', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.logout'))
        ->assertRedirect(route('admin.login'));

    $this->assertGuest('admin');
    $this->assertGuest('web');

    expect(session('toast'))->toMatchArray([
        'type' => 'success',
        'title' => 'تم تسجيل الخروج',
        'message' => 'تم تسجيل الخروج بنجاح.',
    ]);
});

it('does not allow logging out through a GET request', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'admin')
        ->get('/admin/logout')
        ->assertMethodNotAllowed();

    $this->assertAuthenticatedAs($admin, 'admin');
});

it('redirects guests from dashboard pages to the admin login', function (string $routeName) {
    $this->get(route($routeName))->assertRedirect(route('admin.login'));
})->with([
    'dashboard' => 'dashboard.index',
    'users' => 'dashboard.users.index',
    'create user' => 'dashboard.users.create',
    'profile' => 'dashboard.profile.show',
]);

it('redirects guests from the edit user page to the admin login', function () {
    $user = User::factory()->create();

    $this->get(route('dashboard.users.edit', $user))
        ->assertRedirect(route('admin.login'));
});

it('forbids non-admin users authenticated on the admin guard from accessing dashboard pages', function (string $routeName) {
    $customer = User::factory()->create();

    $this->actingAs($customer, 'admin')
        ->get(route($routeName))
        ->assertForbidden();
})->with([
    'dashboard' => 'dashboard.index',
    'users' => 'dashboard.users.index',
    'create user' => 'dashboard.users.create',
    'profile' => 'dashboard.profile.show',
]);

it('forbids non-admin users authenticated on the admin guard from accessing the edit user page', function () {
    $customer = User::factory()->create();
    $target = User::factory()->create();

    $this->actingAs($customer, 'admin')
        ->get(route('dashboard.users.edit', $target))
        ->assertForbidden();
});

it('allows admins to access dashboard pages', function (string $routeName) {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'admin')
        ->get(route($routeName))
        ->assertOk();
})->with([
    'dashboard' => 'dashboard.index',
    'users' => 'dashboard.users.index',
    'create user' => 'dashboard.users.create',
    'profile' => 'dashboard.profile.show',
]);

it('allows admins to access the edit user page', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create();

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.users.edit', $target))
        ->assertOk()
        ->assertSee($target->name);
});

it('redirects authenticated administrators away from the admin login page', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'admin')
        ->get(route('admin.login'))
        ->assertRedirect(route('dashboard.index'));
});

it('does not treat a web customer session as an admin session', function () {
    $customer = User::factory()->create();

    $this->actingAs($customer, 'web')
        ->get(route('dashboard.index'))
        ->assertRedirect(route('admin.login'));

    $this->assertAuthenticatedAs($customer, 'web');
    $this->assertGuest('admin');
});

it('logs out only the admin guard, rotates the session, and keeps the web session authenticated', function () {
    $customer = User::factory()->create();
    $admin = User::factory()->admin()->create();

    Auth::guard('web')->login($customer);
    Auth::guard('admin')->login($admin);

    $oldSessionId = session()->getId();
    $oldToken = session()->token();

    $this->post(route('admin.logout'))
        ->assertRedirect(route('admin.login'));

    expect(session()->getId())->not->toBe($oldSessionId)
        ->and(session()->token())->not->toBe($oldToken)
        ->and(session()->has(Auth::guard('admin')->getName()))->toBeFalse()
        ->and(session()->get(Auth::guard('web')->getName()))->toBe($customer->getAuthIdentifier());

    $this->assertGuest('admin');
    $this->assertAuthenticatedAs($customer, 'web');
});
