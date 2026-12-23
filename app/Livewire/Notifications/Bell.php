<?php

namespace App\Livewire\Notifications;

use App\Models\User;
use App\Notifications\NotificationDestination;
use Illuminate\Contracts\View\View;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class Bell extends Component
{
    public string $variant = 'menu';

    #[Locked]
    public string $guard = 'web';

    #[On('notifications-updated')]
    public function refresh(): void {}

    public function openNotification(string $notificationId): void
    {
        $guard = $this->guardName();
        $user = $this->user();

        if ($user === null) {
            abort(403);
        }

        if (! Str::isUlid($notificationId)) {
            abort(404);
        }

        /** @var DatabaseNotification $notification */
        $notification = $user->notifications()->whereKey($notificationId)->firstOrFail();

        if ($notification->unread()) {
            $notification->markAsRead();
            $this->dispatch('notifications-updated', count: $user->unreadNotifications()->count());
        }

        $url = NotificationDestination::resolve($notification->data, $user, $guard);

        if ($url !== null) {
            $this->redirect($url, navigate: true);

            return;
        }

        $targetRoute = $guard === 'admin' ? 'dashboard.notifications.index' : 'notifications.index';
        $this->redirect(route($targetRoute), navigate: true);
    }

    public function render(): View
    {
        $guard = $this->guardName();
        $user = $this->user();
        $isAdmin = $guard === 'admin';
        $indexRoute = $isAdmin ? 'dashboard.notifications.index' : 'notifications.index';

        /** @var Collection<int, DatabaseNotification> $recent */
        $recent = $user instanceof User
            ? $user->notifications()->latest()->limit(5)->get()
            : collect();

        $unreadCount = $user instanceof User ? $user->unreadNotifications()->count() : 0;

        return view('livewire.notifications.bell', [
            'isAdmin' => $isAdmin,
            'indexRoute' => $indexRoute,
            'recent' => $recent,
            'unreadCount' => $unreadCount,
        ]);
    }

    private function guardName(): string
    {
        if (! in_array($this->guard, ['web', 'admin'], true)) {
            abort(403);
        }

        return $this->guard;
    }

    private function user(): ?User
    {
        $user = Auth::guard($this->guardName())->user();

        return $user instanceof User ? $user : null;
    }
}
