<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\NewUserCreatedNotification;
use App\Notifications\UserPermanentlyDeletedNotification;
use App\Notifications\UserRestoredNotification;
use App\Notifications\UserUpdatedNotification;
use App\Services\Dashboard\Users\ForceDeleteUserService;
use App\Services\Dashboard\Users\RestoreUserService;
use App\Services\Dashboard\Users\UpdateUserService;
use Illuminate\Support\Facades\Notification;

it('notifies other active administrators only when user information changes', function () {
    $actor = User::factory()->admin()->create();
    $admin = User::factory()->admin()->create();
    $deletedAdmin = User::factory()->admin()->create();
    $deletedAdmin->delete();
    $target = User::factory()->create();

    Notification::fake();
    $service = app(UpdateUserService::class);
    $service->handle($target, $target->name, $target->email, UserRole::Customer, $actor);
    Notification::assertNothingSent();

    $service->handle($target, 'Updated Name', $target->email, UserRole::Customer, $actor);
    Notification::assertSentToTimes($admin, UserUpdatedNotification::class, 1);
    Notification::assertNotSentTo($actor, UserUpdatedNotification::class);
    Notification::assertNotSentTo($deletedAdmin, UserUpdatedNotification::class);

    $service->handle($target, 'Updated Name', $target->email, UserRole::Customer, $actor);
    Notification::assertSentToTimes($admin, UserUpdatedNotification::class, 1);
});

it('sends distinct restoration and permanent deletion activity', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create();
    $target->delete();

    Notification::fake();
    app(RestoreUserService::class)->handle($target);
    Notification::assertSentToTimes($admin, UserRestoredNotification::class, 1);
    Notification::assertNotSentTo($admin, NewUserCreatedNotification::class);

    $target->delete();
    Notification::fake();
    app(ForceDeleteUserService::class)->handle($target, $admin);
    Notification::assertSentToTimes($admin, UserPermanentlyDeletedNotification::class, 1);
});
