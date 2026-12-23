<?php

use App\Enums\UserRole;
use App\Livewire\Notifications\Index as NotificationsIndex;
use App\Models\User;
use App\Notifications\NewUserCreatedNotification;
use App\Notifications\NotificationDestination;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Livewire\Livewire;

it('shows only the authenticated user notifications and paginates them', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    for ($i = 1; $i <= 12; $i++) {
        $owner->notifyNow(new NewUserCreatedNotification(
            userId: (string) Str::ulid(),
            userName: "Owner User {$i}",
            userRole: UserRole::Customer,
        ));
    }

    $other->notifyNow(new NewUserCreatedNotification(
        userId: (string) Str::ulid(),
        userName: 'Other Secret User',
        userRole: UserRole::Customer,
    ));

    $component = Livewire::actingAs($owner)
        ->test(NotificationsIndex::class)
        ->assertSee('Owner User')
        ->assertDontSee('Other Secret User')
        ->assertDontSee('قائمة الإشعارات')
        ->assertDontSee('جميع الإشعارات مقروءة');

    $paginator = $component->instance()->notifications;

    expect($paginator->total())->toBe(12)
        ->and($paginator->perPage())->toBe(10)
        ->and($paginator->count())->toBe(10)
        ->and($paginator->hasPages())->toBeTrue()
        ->and($other->notifications()->count())->toBe(1);
});

it('marks only the owner notification as read and rejects foreign or invalid ids', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $owner->notifyNow(new NewUserCreatedNotification(
        userId: (string) Str::ulid(),
        userName: 'Own Event',
        userRole: UserRole::Customer,
    ));

    $other->notifyNow(new NewUserCreatedNotification(
        userId: (string) Str::ulid(),
        userName: 'Other Event',
        userRole: UserRole::Customer,
    ));

    /** @var DatabaseNotification $ownerNotification */
    $ownerNotification = $owner->notifications()->firstOrFail();
    /** @var DatabaseNotification $otherNotification */
    $otherNotification = $other->notifications()->firstOrFail();

    Livewire::actingAs($owner)
        ->test(NotificationsIndex::class)
        ->call('markAsRead', $otherNotification->id)
        ->assertStatus(404);

    expect($otherNotification->fresh()->unread())->toBeTrue();

    Livewire::actingAs($owner)
        ->test(NotificationsIndex::class)
        ->call('markAsRead', 'not-a-ulid')
        ->assertStatus(404);

    Livewire::actingAs($owner)
        ->test(NotificationsIndex::class)
        ->call('markAsRead', $ownerNotification->id)
        ->assertHasNoErrors()
        ->assertDispatched('notifications-updated')
        ->assertDispatched('toast');

    expect($ownerNotification->fresh()->read())->toBeTrue()
        ->and($otherNotification->fresh()->unread())->toBeTrue();
});

it('marks all notifications as read only for the authenticated user', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $owner->notifyNow(new NewUserCreatedNotification(
        userId: (string) Str::ulid(),
        userName: 'Owner One',
        userRole: UserRole::Customer,
    ));
    $owner->notifyNow(new NewUserCreatedNotification(
        userId: (string) Str::ulid(),
        userName: 'Owner Two',
        userRole: UserRole::Customer,
    ));
    $other->notifyNow(new NewUserCreatedNotification(
        userId: (string) Str::ulid(),
        userName: 'Other Unread',
        userRole: UserRole::Customer,
    ));

    Livewire::actingAs($owner)
        ->test(NotificationsIndex::class)
        ->call('markAllAsRead')
        ->assertHasNoErrors()
        ->assertDispatched('notifications-updated', count: 0)
        ->assertDispatched('toast');

    expect($owner->unreadNotifications()->count())->toBe(0)
        ->and($other->unreadNotifications()->count())->toBe(1);
});

it('protects the storefront notification page and admin destinations by guard', function () {
    $this->get(route('notifications.index'))->assertRedirect(route('login'));

    $admin = User::factory()->admin()->create();
    $customer = User::factory()->create();

    $this->actingAs($admin, 'admin')
        ->get(route('notifications.index'))
        ->assertRedirect(route('login'));

    $this->actingAs($customer, 'web')
        ->get(route('notifications.index'))
        ->assertOk();

    expect(NotificationDestination::resolve(['route' => 'dashboard.users.index'], $customer))->toBeNull()
        ->and(NotificationDestination::resolve(['route' => 'dashboard.users.index'], $admin))->toBe('/dashboard/users')
        ->and(NotificationDestination::resolve(['route' => 'dashboard.users.index'], $admin, 'web'))->toBeNull()
        ->and(NotificationDestination::resolve(['route' => 'dashboard.users.index'], $admin, 'admin'))->toBe('/dashboard/users')
        ->and(NotificationDestination::resolve(['route' => 'https://evil.example'], $admin))->toBeNull();
});
