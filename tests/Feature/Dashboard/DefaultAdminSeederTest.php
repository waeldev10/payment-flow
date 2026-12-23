<?php

use App\Enums\UserRole;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DefaultAdminSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    config()->set('auth.default_admin', [
        'name' => 'Default Admin',
        'email' => 'Admin@Example.com ',
        'password' => 'secure123',
    ]);
});

it('creates the default administrator from configuration', function () {
    $this->seed(DefaultAdminSeeder::class);

    $admin = User::where('email', 'admin@example.com')->first();

    expect($admin)->not->toBeNull()
        ->and($admin->name)->toBe('Default Admin')
        ->and($admin->role)->toBe(UserRole::Admin)
        ->and(Hash::check('secure123', $admin->password))->toBeTrue();
});

it('is idempotent and does not overwrite an existing active admin', function () {
    $existing = User::factory()->admin()->create([
        'name' => 'Existing Admin',
        'email' => 'admin@example.com',
        'password' => 'existing-password',
    ]);

    config()->set('auth.default_admin.name', 'Changed Name');
    config()->set('auth.default_admin.password', 'changed123');

    $this->seed(DefaultAdminSeeder::class);
    $this->seed(DefaultAdminSeeder::class);

    expect(User::withTrashed()->where('email', 'admin@example.com')->count())->toBe(1);

    $existing->refresh();

    expect($existing->name)->toBe('Existing Admin')
        ->and(Hash::check('existing-password', $existing->password))->toBeTrue();
});

it('fails when the email belongs to a customer', function () {
    $customer = User::factory()->create(['email' => 'admin@example.com']);

    expect(fn () => $this->seed(DefaultAdminSeeder::class))
        ->toThrow(RuntimeException::class, 'non-admin user already exists');

    expect($customer->fresh()->role)->toBe(UserRole::Customer)
        ->and(User::withTrashed()->where('email', 'admin@example.com')->count())->toBe(1);
});

it('fails when the email belongs to a soft-deleted user without restoring it', function () {
    $deleted = User::factory()->admin()->create(['email' => 'admin@example.com']);
    $deleted->delete();

    expect(fn () => $this->seed(DefaultAdminSeeder::class))
        ->toThrow(RuntimeException::class, 'soft-deleted user already exists');

    expect($deleted->fresh()->trashed())->toBeTrue();
});

it('fails safely when required configuration is missing', function (string $key) {
    config()->set('auth.default_admin.'.$key, null);

    expect(fn () => $this->seed(DefaultAdminSeeder::class))
        ->toThrow(RuntimeException::class);

    expect(User::withTrashed()->count())->toBe(0);
})->with(['email', 'password']);

it('fails safely when configuration is invalid', function (array $overrides) {
    config()->set('auth.default_admin', array_merge(config('auth.default_admin'), $overrides));

    expect(fn () => $this->seed(DefaultAdminSeeder::class))
        ->toThrow(RuntimeException::class);

    expect(User::withTrashed()->count())->toBe(0);
})->with([
    'invalid email' => [['email' => 'not-an-email']],
    'weak password' => [['password' => 'short']],
    'password below minimum length' => [['password' => '1234567']],
    'empty name' => [['name' => '   ']],
]);

it('accepts passwords without character composition requirements', function (string $password) {
    config()->set('auth.default_admin.password', $password);

    $this->seed(DefaultAdminSeeder::class);

    $admin = User::where('email', 'admin@example.com')->first();

    expect($admin)->not->toBeNull()
        ->and(Hash::check($password, $admin->password))->toBeTrue();
})->with([
    'letters only' => ['onlyletters'],
    'numbers only' => ['12345678'],
    'symbols only' => ['!@#$%^&*'],
    'mixed characters' => ['secure123'],
]);

it('seeds the default administrator through the database seeder', function () {
    $this->seed();
    $this->seed();

    expect(User::where('email', 'admin@example.com')->where('role', UserRole::Admin)->exists())->toBeTrue();
    expect(Product::query()->where('slug', 'like', 'demo-%')->count())->toBe(10)
        ->and(Product::query()->where('slug', 'demo-premium-wireless-headphones')->value('name'))->toBe('سماعات رأس لاسلكية فاخرة');
});
