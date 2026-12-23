<?php

use App\Livewire\Dashboard\Profile\UpdatePassword;
use App\Livewire\Dashboard\Profile\UpdateProfile;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

it('allows an admin to update their name and email', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin, 'admin')
        ->test(UpdateProfile::class)
        ->set('name', 'Updated Admin')
        ->set('email', 'updated@example.com')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.profile.show'));

    expect($admin->fresh())
        ->name->toBe('Updated Admin')
        ->email->toBe('updated@example.com');

    expect(session('toast'))->toMatchArray([
        'type' => 'success',
        'message' => 'تم تحديث بيانات الملف الشخصي.',
    ]);
});

it('rejects an email already used by another user', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->create(['email' => 'taken@example.com']);

    Livewire::actingAs($admin, 'admin')
        ->test(UpdateProfile::class)
        ->set('name', $admin->name)
        ->set('email', 'taken@example.com')
        ->call('save')
        ->assertHasErrors(['email' => 'هذا البريد الإلكتروني مستخدم بالفعل.']);

    expect($admin->fresh()->email)->not->toBe('taken@example.com');
});

it('keeps the admin email when updating only the name', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin, 'admin')
        ->test(UpdateProfile::class)
        ->set('name', 'Same Email Admin')
        ->set('email', $admin->email)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard.profile.show'));

    expect($admin->fresh()->name)->toBe('Same Email Admin');
});

it('validates the profile update input', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin, 'admin')
        ->test(UpdateProfile::class)
        ->set('name', '')
        ->set('email', 'invalid-email')
        ->call('save')
        ->assertHasErrors(['name', 'email']);
});

it('updates the password when the current password is correct', function () {
    $admin = User::factory()->admin()->create(['password' => 'old-password']);

    Livewire::actingAs($admin, 'admin')
        ->test(UpdatePassword::class)
        ->set('current_password', 'old-password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast')
        ->assertSet('current_password', '')
        ->assertSet('password', '')
        ->assertSet('password_confirmation', '');

    expect(Hash::check('new-password', $admin->fresh()->password))->toBeTrue();
});

it('rejects a wrong current password', function () {
    $admin = User::factory()->admin()->create(['password' => 'old-password']);

    Livewire::actingAs($admin, 'admin')
        ->test(UpdatePassword::class)
        ->set('current_password', 'wrong-password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('save')
        ->assertHasErrors(['current_password' => 'كلمة المرور الحالية غير صحيحة.']);

    expect(Hash::check('old-password', $admin->fresh()->password))->toBeTrue();
});

it('requires password confirmation when updating the password', function () {
    $admin = User::factory()->admin()->create(['password' => 'old-password']);

    Livewire::actingAs($admin, 'admin')
        ->test(UpdatePassword::class)
        ->set('current_password', 'old-password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'different-password')
        ->call('save')
        ->assertHasErrors('password');

    expect(Hash::check('old-password', $admin->fresh()->password))->toBeTrue();
});

it('shows the authenticated admin details on the profile page', function () {
    $admin = User::factory()->admin()->create([
        'name' => 'Profile Admin',
        'email' => 'profile@example.com',
    ]);

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.profile.show'))
        ->assertOk()
        ->assertSee('Profile Admin')
        ->assertSee('profile@example.com')
        ->assertSeeLivewire(UpdateProfile::class)
        ->assertSeeLivewire(UpdatePassword::class);
});

it('forbids customers from updating profiles', function () {
    $customer = User::factory()->create();

    Livewire::actingAs($customer, 'admin')
        ->test(UpdateProfile::class)
        ->assertStatus(403);

    Livewire::actingAs($customer, 'admin')
        ->test(UpdatePassword::class)
        ->assertStatus(403);

    expect($customer->fresh()->name)->not->toBe('Nope');
});
