<?php

use App\Enums\UserRole;
use App\Livewire\Dashboard\Users\Create as CreateUser;
use App\Livewire\Notifications\Bell;
use App\Models\User;
use App\Notifications\NewUserCreatedNotification;
use App\Notifications\NotificationDestination;
use App\Notifications\UserDeletedNotification;
use App\Notifications\UserPermanentlyDeletedNotification;
use App\Notifications\UserRestoredNotification;
use App\Observers\UserObserver;
use App\Services\Dashboard\Users\DeleteUserService;
use App\Services\Dashboard\Users\ForceDeleteUserService;
use App\Services\Dashboard\Users\RestoreUserService;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

it('notifies only active administrators when a new user is created', function () {
    $activeAdmin = User::factory()->admin()->create(['name' => 'Active Admin']);
    $deletedAdmin = User::factory()->admin()->create(['name' => 'Deleted Admin']);
    $deletedAdmin->delete();
    $customer = User::factory()->create(['name' => 'Existing Customer']);

    Notification::fake();

    $newAdmin = User::factory()->admin()->create(['name' => 'New Admin']);

    Notification::assertSentToTimes($activeAdmin, NewUserCreatedNotification::class, 1);
    Notification::assertSentTo(
        $activeAdmin,
        NewUserCreatedNotification::class,
        fn (NewUserCreatedNotification $notification): bool => $notification->userId === $newAdmin->id
            && $notification->userName === 'New Admin'
            && $notification->userRole === UserRole::Admin,
    );

    Notification::assertNotSentTo($deletedAdmin, NewUserCreatedNotification::class);
    Notification::assertNotSentTo($customer, NewUserCreatedNotification::class);
    Notification::assertNotSentTo($newAdmin, NewUserCreatedNotification::class);
});

it('dispatches exactly one new user notification per active admin from dashboard creation', function () {
    $adminOne = User::factory()->admin()->create();
    $adminTwo = User::factory()->admin()->create();

    Notification::fake();

    Livewire::actingAs($adminOne, 'admin')
        ->test(CreateUser::class)
        ->set('name', 'Sara Customer')
        ->set('email', 'sara@example.com')
        ->set('password', 'password123')
        ->set('password_confirmation', 'password123')
        ->set('role', 'customer')
        ->call('save')
        ->assertHasNoErrors();

    Notification::assertSentToTimes($adminOne, NewUserCreatedNotification::class, 1);
    Notification::assertSentToTimes($adminTwo, NewUserCreatedNotification::class, 1);
});

it('notifies administrators of restoration without creating a new user notification', function () {
    $admin = User::factory()->admin()->create();
    $deleted = User::factory()->create();
    $deleted->delete();

    Notification::fake();

    app(RestoreUserService::class)->handle($deleted);

    Notification::assertSentToTimes($admin, UserRestoredNotification::class, 1);
    Notification::assertNotSentTo($admin, NewUserCreatedNotification::class);
});

it('prevents duplicate new user notifications for the same user and administrator', function () {
    $admin = User::factory()->admin()->create();
    $newUser = User::factory()->create(['name' => 'Repeated User']);

    $admin->notifyNow(new NewUserCreatedNotification(
        userId: $newUser->id,
        userName: $newUser->name,
        userRole: $newUser->role,
    ));

    $stored = $admin->notifications()->first();
    expect($stored)->not->toBeNull()
        ->and(Str::isUlid($stored->id))->toBeTrue();

    Notification::fake();

    app(UserObserver::class)->created($newUser);

    Notification::assertNothingSent();
});

it('protects the admin notifications page by admin guard and role', function () {
    $this->get(route('dashboard.notifications.index'))->assertRedirect(route('admin.login'));

    $customer = User::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($customer, 'web')
        ->get(route('dashboard.notifications.index'))
        ->assertRedirect(route('admin.login'));

    $this->actingAs($customer, 'admin')
        ->get(route('dashboard.notifications.index'))
        ->assertStatus(403);

    Auth::guard('web')->logout();

    $this->actingAs($admin, 'admin')
        ->get(route('dashboard.notifications.index'))
        ->assertOk();
});

it('prevents opening another user notification from the bell component and redirects admins safely', function () {
    $admin = User::factory()->admin()->create();
    $other = User::factory()->create();

    $admin->notifyNow(new NewUserCreatedNotification(
        userId: (string) Str::ulid(),
        userName: 'Bell User',
        userRole: UserRole::Customer,
    ));

    $other->notifyNow(new NewUserCreatedNotification(
        userId: (string) Str::ulid(),
        userName: 'Foreign Bell User',
        userRole: UserRole::Customer,
    ));

    /** @var DatabaseNotification $adminNotification */
    $adminNotification = $admin->notifications()->firstOrFail();
    /** @var DatabaseNotification $otherNotification */
    $otherNotification = $other->notifications()->firstOrFail();

    Livewire::actingAs($admin, 'admin')
        ->test(Bell::class, ['guard' => 'admin'])
        ->call('openNotification', $otherNotification->id)
        ->assertStatus(404);

    Livewire::actingAs($admin, 'admin')
        ->test(Bell::class, ['guard' => 'admin'])
        ->call('openNotification', $adminNotification->id)
        ->assertHasNoErrors()
        ->assertRedirect('/dashboard/users');

    expect($adminNotification->fresh()->read())->toBeTrue();
});

it('notifies only active administrators when a user is soft deleted', function () {
    $actor = User::factory()->admin()->create(['name' => 'Actor Admin']);
    $otherAdmin = User::factory()->admin()->create(['name' => 'Other Admin']);
    $deletedAdmin = User::factory()->admin()->create(['name' => 'Already Deleted Admin']);
    $deletedAdmin->delete();
    $target = User::factory()->create(['name' => 'Target Customer']);

    Notification::fake();

    app(DeleteUserService::class)->handle($target, $actor);

    Notification::assertSentToTimes($actor, UserDeletedNotification::class, 1);
    Notification::assertSentToTimes($otherAdmin, UserDeletedNotification::class, 1);
    Notification::assertSentTo(
        $actor,
        UserDeletedNotification::class,
        fn (UserDeletedNotification $notification): bool => $notification->userId === $target->id
            && $notification->userName === 'Target Customer'
            && $notification->userRole === UserRole::Customer
            && $notification->toArray($actor)['operation'] === 'soft_delete'
            && $notification->toArray($actor)['route_parameters'] === ['tab' => 'deleted'],
    );
    Notification::assertNotSentTo($deletedAdmin, UserDeletedNotification::class);
    Notification::assertNotSentTo($target, UserDeletedNotification::class);

    expect(NotificationDestination::resolve([
        'route' => 'dashboard.users.index',
        'route_parameters' => ['tab' => 'deleted'],
    ], $actor))->toBe('/dashboard/users?tab=deleted');
});

it('only sends permanent deletion notifications after a successful force delete', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create();

    Notification::fake();

    expect(fn () => app(DeleteUserService::class)->handle($admin, $admin))
        ->toThrow(ValidationException::class);

    Notification::assertNothingSent();

    $target->delete();
    Notification::fake();

    app(ForceDeleteUserService::class)->handle($target, $admin);

    Notification::assertSentToTimes($admin, UserPermanentlyDeletedNotification::class, 1);
});

it('prevents duplicate deletion notifications for the same soft delete event', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create(['name' => 'Once Deleted']);
    $target->delete();

    $deletedAt = $target->deleted_at?->toIso8601String() ?? '';

    $admin->notifyNow(new UserDeletedNotification(
        userId: $target->id,
        userName: $target->name,
        userRole: $target->role,
        deletedAt: $deletedAt,
    ));

    Notification::fake();

    app(UserObserver::class)->deleted($target);

    Notification::assertNothingSent();
});
