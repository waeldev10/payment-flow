<?php

use App\Enums\UserRole;
use App\Livewire\Dashboard\Users\Create;
use App\Livewire\Dashboard\Users\Edit;
use App\Livewire\Dashboard\Users\Index;
use App\Models\Product;
use App\Models\User;
use App\Services\Dashboard\Users\DeleteUserService;
use App\Services\Dashboard\Users\ListUsersService;
use App\Services\Dashboard\Users\UpdateUserService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

it('lists active users with search, role filter, and pagination', function () {
    $admin = User::factory()->admin()->create(['name' => 'Admin One']);
    $customers = User::factory()->count(12)->create(['role' => UserRole::Customer]);
    $deleted = User::factory()->create(['name' => 'Deleted User']);
    $deleted->delete();

    $service = app(ListUsersService::class);

    $page = $service->handle(search: '', role: null, trashed: false);

    expect($page->total())->toBe(13)
        ->and($page->perPage())->toBe(10)
        ->and($page->count())->toBe(10);

    $filtered = $service->handle(search: $customers->first()->email, role: null, trashed: false);

    expect($filtered->total())->toBe(1);

    $admins = $service->handle(search: '', role: UserRole::Admin, trashed: false);

    expect($admins->total())->toBe(1)
        ->and($admins->first()->is($admin))->toBeTrue();

    $deletedUsers = $service->handle(search: '', role: null, trashed: true);

    expect($deletedUsers->total())->toBe(1)
        ->and($deletedUsers->first()->name)->toBe('Deleted User');
});

it('searches, filters, and switches between active and deleted users', function () {
    $admin = User::factory()->admin()->create(['name' => 'Admin One']);
    User::factory()->create(['name' => 'Khaled Customer']);
    $deleted = User::factory()->create(['name' => 'Old Account']);
    $deleted->delete();

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->assertSee('Khaled Customer')
        ->assertDontSee('Old Account')
        ->set('search', 'khaled')
        ->assertSee('Khaled Customer')
        ->assertDontSee('Admin One')
        ->call('clearSearch')
        ->assertSet('search', '')
        ->assertSet('role', '')
        ->assertSet('appliedRole', '')
        ->assertSee('Khaled Customer')
        ->assertSee('Admin One')
        ->set('role', 'admin')
        ->assertSee('Khaled Customer')
        ->assertSee('Admin One')
        ->call('applyFilters')
        ->assertSee('Admin One')
        ->assertDontSee('Khaled Customer')
        ->call('clearSearch')
        ->assertSet('search', '')
        ->assertSet('role', '')
        ->assertSet('appliedRole', '')
        ->assertSee('Khaled Customer')
        ->set('tab', 'deleted')
        ->assertSee('Old Account')
        ->assertDontSee('Khaled Customer')
        ->set('tab', 'active')
        ->assertSee('Khaled Customer')
        ->assertDontSee('Old Account');
});

it('soft deletes and restores users through Livewire actions', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create(['name' => 'Target User']);

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->call('deleteUser', $target->id)
        ->assertHasNoErrors()
        ->assertDispatched('toast');

    expect($target->fresh()->trashed())->toBeTrue();

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->set('tab', 'deleted')
        ->call('restoreUser', $target->id)
        ->assertHasNoErrors()
        ->assertDispatched('toast');

    expect($target->fresh()->trashed())->toBeFalse();
});

it('hides the delete action for the current admin account', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->assertDontSee('aria-label="حذف المستخدم"', false)
        ->assertSee('aria-label="تعديل المستخدم"', false);
});

it('prevents an admin from deleting their own account', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->call('deleteUser', $admin->id)
        ->assertStatus(403);

    expect($admin->fresh()->trashed())->toBeFalse();
});

it('prevents deleting the last active admin', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create();

    expect(fn () => app(DeleteUserService::class)->handle($admin, $customer))
        ->toThrow(ValidationException::class);

    expect($admin->fresh()->trashed())->toBeFalse();
});

it('creates a new user from the dashboard form', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin, 'admin')
        ->test(Create::class)
        ->set('name', 'New Customer')
        ->set('email', 'New@Example.com')
        ->set('password', 'password123')
        ->set('password_confirmation', 'password123')
        ->set('role', 'customer')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.users.index'));

    $user = User::where('email', 'new@example.com')->first();

    expect($user)->not->toBeNull()
        ->and($user->role)->toBe(UserRole::Customer)
        ->and(Hash::check('password123', $user->password))->toBeTrue();

    expect(session('toast'))->toMatchArray([
        'type' => 'success',
        'message' => 'تم إنشاء المستخدم بنجاح.',
    ]);
});

it('validates user creation input', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->create(['email' => 'taken@example.com']);

    Livewire::actingAs($admin, 'admin')
        ->test(Create::class)
        ->set('name', '')
        ->set('email', 'taken@example.com')
        ->set('password', 'short')
        ->set('password_confirmation', 'different')
        ->set('role', 'super-admin')
        ->call('save')
        ->assertHasErrors([
            'name',
            'email' => 'هذا البريد الإلكتروني مستخدم بالفعل.',
            'password',
            'role' => 'الصلاحية المحددة غير صالحة.',
        ]);

    expect(User::where('email', 'taken@example.com')->count())->toBe(1);
});

it('updates a user from the edit form and preserves filters', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create([
        'name' => 'Old Name',
        'email' => 'old@example.com',
    ]);

    Livewire::actingAs($admin, 'admin')
        ->test(Edit::class, ['user' => $target, 'filters' => ['q' => 'old', 'tab' => 'deleted']])
        ->set('name', 'New Name')
        ->set('email', 'new@example.com')
        ->set('role', 'admin')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.users.index', ['q' => 'old', 'tab' => 'deleted']));

    expect($target->fresh())
        ->name->toBe('New Name')
        ->email->toBe('new@example.com')
        ->role->toBe(UserRole::Admin);
});

it('keeps the same email when updating a user', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create(['email' => 'same@example.com']);

    Livewire::actingAs($admin, 'admin')
        ->test(Edit::class, ['user' => $target])
        ->set('name', 'Renamed User')
        ->set('email', 'same@example.com')
        ->set('role', 'customer')
        ->call('save')
        ->assertHasNoErrors();

    expect($target->fresh()->name)->toBe('Renamed User');
});

it('rejects an email already used by another user when editing', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->create(['email' => 'taken@example.com']);
    $target = User::factory()->create();

    Livewire::actingAs($admin, 'admin')
        ->test(Edit::class, ['user' => $target])
        ->set('name', $target->name)
        ->set('email', 'taken@example.com')
        ->set('role', $target->role->value)
        ->call('save')
        ->assertHasErrors(['email' => 'هذا البريد الإلكتروني مستخدم بالفعل.']);

    expect($target->fresh()->email)->not->toBe('taken@example.com');
});

it('updates another administrator details while keeping the role field available', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->admin()->create(['name' => 'Other Admin']);

    Livewire::actingAs($admin, 'admin')
        ->test(Edit::class, ['user' => $target])
        ->assertSee('id="edit_role"', false)
        ->set('name', 'Renamed Admin')
        ->set('email', 'renamed-admin@example.com')
        ->set('role', 'admin')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.users.index'));

    expect($target->fresh())
        ->name->toBe('Renamed Admin')
        ->email->toBe('renamed-admin@example.com')
        ->role->toBe(UserRole::Admin);
});

it('allows an administrator to change another administrator role', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->admin()->create();

    Livewire::actingAs($admin, 'admin')
        ->test(Edit::class, ['user' => $target])
        ->assertSee('id="edit_role"', false)
        ->set('role', 'customer')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.users.index'));

    expect($target->fresh()->role)->toBe(UserRole::Customer);
});

it('hides the role field and rejects forged self role values', function (string $role) {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin, 'admin')
        ->test(Edit::class, ['user' => $admin])
        ->assertDontSee('id="edit_role"', false)
        ->set('role', $role)
        ->call('save')
        ->assertHasErrors(['role' => 'لا يمكنك تغيير دور حسابك من هذا النموذج.'])
        ->assertDispatched('toast');

    expect($admin->fresh()->role)->toBe(UserRole::Admin);
})->with(['customer', 'super-admin']);

it('prevents an administrator from changing their own role through the update service', function () {
    $admin = User::factory()->admin()->create();

    expect(fn () => app(UpdateUserService::class)->handle(
        target: $admin,
        name: $admin->name,
        email: $admin->email,
        role: UserRole::Customer,
        actor: $admin,
    ))->toThrow(ValidationException::class);

    expect($admin->fresh()->role)->toBe(UserRole::Admin);
});

it('prevents changing the role of the last active admin', function () {
    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create();

    expect(fn () => app(UpdateUserService::class)->handle(
        target: $admin,
        name: $admin->name,
        email: $admin->email,
        role: UserRole::Customer,
        actor: $customer,
    ))->toThrow(ValidationException::class);

    expect($admin->fresh()->role)->toBe(UserRole::Admin);
});

it('forbids customers from managing users', function () {
    $customer = User::factory()->create();

    Livewire::actingAs($customer, 'admin')
        ->test(Create::class)
        ->assertStatus(403);

    Livewire::actingAs($customer, 'admin')
        ->test(Index::class)
        ->assertStatus(403);

    Livewire::actingAs($customer, 'admin')
        ->test(Edit::class, ['user' => $customer])
        ->assertStatus(403);

    expect(User::where('email', 'nope@example.com')->exists())->toBeFalse();
});

it('keeps soft-deleted users visible to their orders and products', function () {
    $customer = User::factory()->create();
    $product = Product::create([
        'created_by' => $customer->id,
        'name' => 'Demo Product',
        'slug' => 'demo-product',
        'price' => 1000,
        'currency' => 'USD',
        'is_active' => true,
    ]);

    $customer->delete();

    expect($product->fresh()->creator?->id)->toBe($customer->id);
});

it('blocks permanent deletion when a soft-deleted user has linked products', function () {
    $admin = User::factory()->admin()->create();
    $creator = User::factory()->create();

    Product::create([
        'created_by' => $creator->id,
        'name' => 'Linked Product',
        'slug' => 'linked-product',
        'price' => 1500,
        'currency' => 'USD',
        'is_active' => true,
    ]);

    $creator->delete();

    Livewire::actingAs($admin, 'admin')
        ->test(Index::class)
        ->set('tab', 'deleted')
        ->call('forceDeleteUser', $creator->id)
        ->assertHasErrors(['user'])
        ->assertDispatched('toast');

    expect(User::withTrashed()->whereKey($creator->id)->exists())->toBeTrue();
});

it('forbids customers from deleting, restoring, or force deleting users', function () {
    $customer = User::factory()->create();
    $target = User::factory()->create();
    $deleted = User::factory()->create();
    $deleted->delete();

    Livewire::actingAs($customer, 'admin')
        ->test(Index::class)
        ->assertStatus(403);

    expect($customer->can('delete', $target))->toBeFalse()
        ->and($customer->can('restore', $deleted))->toBeFalse()
        ->and($customer->can('forceDelete', $deleted))->toBeFalse();
});
