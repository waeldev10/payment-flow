<?php

namespace App\Livewire\Notifications;

use App\Models\Notification;
use App\Models\User;
use App\Notifications\NotificationDestination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(except: 'all')]
    public string $filter = 'all';

    #[Locked]
    public string $guard = 'web';

    public function setFilter(string $filter): void
    {
        if (! in_array($filter, ['all', 'unread', 'read', 'trash'], true)) {
            abort(404);
        }

        $this->filter = $filter;
        $this->resetPage();
        unset($this->notifications);
    }

    public function deleteNotification(string $id): void
    {
        $this->findNotification($id)->delete();
        $this->changed('تم نقل الإشعار إلى المحذوفات.');
    }

    public function restoreNotification(string $id): void
    {
        $this->findNotification($id, true)->restore();
        $this->changed('تمت استعادة الإشعار.');
    }

    public function forceDeleteNotification(string $id): void
    {
        $this->findNotification($id, true)->forceDelete();
        $this->changed('تم حذف الإشعار نهائيا.');
    }

    public function clearTrash(): void
    {
        $this->user()->notifications()->onlyTrashed()->forceDelete();
        $this->changed('تم حذف محتويات سلة المحذوفات نهائيا.');
    }

    public function deleteAll(): void
    {
        $this->user()->notifications()->delete();
        $this->changed('تم نقل جميع الإشعارات إلى المحذوفات.');
    }

    private function findNotification(string $id, bool $trashed = false): Notification
    {
        if (! Str::isUlid($id)) {
            abort(404);
        }

        $query = $this->user()->notifications();

        if ($trashed) {
            $query->onlyTrashed();
        }

        return $query->whereKey($id)->firstOrFail();
    }

    private function changed(string $message): void
    {
        unset($this->notifications, $this->unreadCount);
        $this->resetPage();
        $this->dispatch('notifications-updated', count: $this->unreadCount());
        $this->dispatch('toast', type: 'success', title: 'تم التحديث', message: $message);
    }

    #[On('notifications-updated')]
    public function refresh(): void
    {
        unset($this->notifications, $this->unreadCount);
    }

    public function markAsRead(string $notificationId): void
    {
        $user = $this->user();

        if (! Str::isUlid($notificationId)) {
            abort(404);
        }

        /** @var DatabaseNotification $notification */
        $notification = $user->notifications()->whereKey($notificationId)->firstOrFail();

        if ($notification->unread()) {
            $notification->markAsRead();
        }

        unset($this->notifications, $this->unreadCount);

        $this->dispatch('notifications-updated', count: $this->unreadCount());
        $this->dispatch('toast', type: 'success', title: 'تم التحديث', message: 'تم تحديد الإشعار كمقروء.');
    }

    public function markAllAsRead(): void
    {
        $user = $this->user();

        $user->unreadNotifications()->update(['read_at' => now()]);

        unset($this->notifications, $this->unreadCount);

        $this->dispatch('notifications-updated', count: 0);

        $this->dispatch('toast', type: 'success', title: 'تم التحديث', message: 'تم تحديد جميع الإشعارات كمقروءة.');
    }

    public function openNotification(string $notificationId): void
    {
        $user = $this->user();

        if (! Str::isUlid($notificationId)) {
            abort(404);
        }

        /** @var DatabaseNotification $notification */
        $notification = $user->notifications()->whereKey($notificationId)->firstOrFail();

        if ($notification->unread()) {
            $notification->markAsRead();
            unset($this->notifications, $this->unreadCount);
            $this->dispatch('notifications-updated', count: $this->unreadCount());
        }

        $url = NotificationDestination::resolve($notification->data, $user, $this->guardName());

        if ($url !== null) {
            $this->redirect($url, navigate: true);

            return;
        }

        $this->dispatch('toast', type: 'info', title: 'الإشعار', message: 'لا يوجد رابط مباشر مرتبط بهذا الإشعار.');
    }

    /**
     * @return LengthAwarePaginator<int, Notification>
     */
    #[Computed]
    public function notifications(): LengthAwarePaginator
    {
        $query = $this->user()->notifications()->reorder()->latest();

        match ($this->filter) {
            'unread' => $query->whereNull('read_at'),
            'read' => $query->whereNotNull('read_at'),
            'trash' => $query->onlyTrashed(),
            default => null,
        };

        return $query->paginate(10);
    }

    #[Computed]
    public function unreadCount(): int
    {
        return $this->user()->unreadNotifications()->count();
    }

    public function render(): View
    {
        $guard = $this->guardName();

        return view('livewire.notifications.index', [
            'currentUser' => Auth::guard($guard)->user(),
            'notificationGuard' => $guard,
        ]);
    }

    private function guardName(): string
    {
        if (! in_array($this->guard, ['web', 'admin'], true)) {
            abort(403);
        }

        return $this->guard;
    }

    private function user(): User
    {
        $user = Auth::guard($this->guardName())->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
