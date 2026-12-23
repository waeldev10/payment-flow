<?php

use App\Enums\UserRole;
use App\Livewire\Notifications\Index;
use App\Models\User;
use App\Notifications\NewUserCreatedNotification;
use Illuminate\Support\Str;
use Livewire\Livewire;

it('moves and restores notifications while retaining their read status', function () {
    $user = User::factory()->create();
    $user->notifyNow(new NewUserCreatedNotification((string) Str::ulid(), 'Example', UserRole::Customer));
    $notification = $user->notifications()->sole();
    $notification->markAsRead();

    Livewire::actingAs($user)->test(Index::class)
        ->call('deleteNotification', $notification->id)
        ->call('setFilter', 'trash')
        ->assertSee('Example')
        ->call('restoreNotification', $notification->id);

    expect($user->notifications()->whereKey($notification->id)->firstOrFail()->read())->toBeTrue();
});

it('clears only the current users notifications and permanently removes only their trash', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    foreach ([$user, $other] as $recipient) {
        $recipient->notifyNow(new NewUserCreatedNotification((string) Str::ulid(), 'Example', UserRole::Customer));
    }

    Livewire::actingAs($user)->test(Index::class)->call('deleteAll')->call('clearTrash');

    expect($user->notifications()->withTrashed()->count())->toBe(0)
        ->and($other->notifications()->count())->toBe(1);
});

it('rejects foreign and invalid notification identifiers', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $other->notifyNow(new NewUserCreatedNotification((string) Str::ulid(), 'Other', UserRole::Customer));
    $id = $other->notifications()->sole()->id;

    Livewire::actingAs($user)->test(Index::class)->call('deleteNotification', $id)->assertStatus(404);
    Livewire::actingAs($user)->test(Index::class)->call('deleteNotification', 'invalid')->assertStatus(404);
    $other->notifications()->whereKey($id)->delete();
    Livewire::actingAs($user)->test(Index::class)->call('restoreNotification', $id)->assertStatus(404);
    Livewire::actingAs($user)->test(Index::class)->call('forceDeleteNotification', $id)->assertStatus(404);
    expect($other->notifications()->onlyTrashed()->whereKey($id)->exists())->toBeTrue();
});

it('permanently deletes a single trashed notification', function () {
    $user = User::factory()->create();
    $user->notifyNow(new NewUserCreatedNotification((string) Str::ulid(), 'Example', UserRole::Customer));
    $id = $user->notifications()->sole()->id;

    Livewire::actingAs($user)->test(Index::class)
        ->call('deleteNotification', $id)
        ->call('forceDeleteNotification', $id);

    expect($user->notifications()->withTrashed()->whereKey($id)->exists())->toBeFalse();
});
