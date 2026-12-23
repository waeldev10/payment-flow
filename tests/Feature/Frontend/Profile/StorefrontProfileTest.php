<?php

use App\Livewire\Profile\UpdatePassword;
use App\Livewire\Profile\UpdateProfile;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

it('allows a customer to update their profile on the web guard', function () {
    $customer = User::factory()->create([
        'name' => 'Old Customer',
        'email' => 'old-customer@example.com',
    ]);

    Livewire::actingAs($customer, 'web')
        ->test(UpdateProfile::class)
        ->set('name', 'Updated Customer')
        ->set('email', 'updated-customer@example.com')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('profile.show'));

    expect($customer->fresh())
        ->name->toBe('Updated Customer')
        ->email->toBe('updated-customer@example.com');
});

it('shows account details and places editable name and email on separate profile rows', function () {
    $customer = User::factory()->create();

    $this->actingAs($customer, 'web')
        ->get(route('profile.show'))
        ->assertOk()
        ->assertSee($customer->email)
        ->assertSee('profile_name')
        ->assertSee('profile_email')
        ->assertSee('grid min-w-0 gap-5');
});

it('allows a customer to update their password on the web guard', function () {
    $customer = User::factory()->create(['password' => 'old-password']);

    Livewire::actingAs($customer, 'web')
        ->test(UpdatePassword::class)
        ->set('current_password', 'old-password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('current_password', '')
        ->assertSet('password', '')
        ->assertSet('password_confirmation', '');

    expect(Hash::check('new-password', $customer->fresh()->password))->toBeTrue();
});

it('rejects a wrong current password on the storefront profile', function () {
    $customer = User::factory()->create(['password' => 'old-password']);

    Livewire::actingAs($customer, 'web')
        ->test(UpdatePassword::class)
        ->set('current_password', 'wrong-password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('save')
        ->assertHasErrors(['current_password' => 'كلمة المرور الحالية غير صحيحة.']);

    expect(Hash::check('old-password', $customer->fresh()->password))->toBeTrue();
});

it('does not use an admin guard session for storefront profile components', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin, 'admin')
        ->test(UpdateProfile::class)
        ->assertStatus(403);

    Livewire::actingAs($admin, 'admin')
        ->test(UpdatePassword::class)
        ->assertStatus(403);
});
