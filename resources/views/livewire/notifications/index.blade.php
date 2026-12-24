@php
    $tones = [
        'success' => 'bg-success/10 text-success border-success/20',
        'info' => 'bg-primary/10 text-primary border-primary/20',
        'warning' => 'bg-warning/10 text-warning border-warning/20',
        'danger' => 'bg-destructive/10 text-destructive border-destructive/20',
        'destructive' => 'bg-destructive/10 text-destructive border-destructive/20',
        'neutral' => 'bg-muted text-muted-foreground border-border',
    ];
@endphp

<div
    class="space-y-4"
    x-data="{
        confirm: { open: false, action: null, id: null, processing: false },
        openConfirm(action, id = null) { this.confirm = { open: true, action, id, processing: false }; },
        closeConfirm() {
            if (this.confirm.processing) {
                return;
            }

            this.confirm = { open: false, action: null, id: null, processing: false };
        },
        async confirmAction() {
            if (!this.confirm.action || this.confirm.processing) {
                return;
            }

            const action = this.confirm.action;
            const id = this.confirm.id;

            this.confirm.processing = true;

            try {
                if (action === 'delete') {
                    await $wire.deleteNotification(id);
                } else if (action === 'force') {
                    await $wire.forceDeleteNotification(id);
                } else if (action === 'trash') {
                    await $wire.clearTrash();
                } else if (action === 'all') {
                    await $wire.deleteAll();
                } else if (action === 'restore') {
                    await $wire.restoreNotification(id);
                }

                this.confirm.action = null;
                this.confirm.id = null;
            } finally {
                this.confirm.processing = false;
                this.closeConfirm();
            }
        }
    }"
    @keydown.escape.window="closeConfirm()"
>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <p class="mt-0.5 text-xs text-muted-foreground">
                @if ($this->unreadCount > 0)
                    لديك {{ $this->unreadCount }} إشعار غير مقروء
                @else
                    لا توجد إشعارات غير مقروءة
                @endif
            </p>
        </div>

        @if ($this->unreadCount > 0)
            <x-ui.button
                :flat="true"
                type="button"
                variant="secondary"
                size="md"
                wire:click="markAllAsRead"
                wire:target="markAllAsRead"
                wire:loading.attr="disabled"
            >
                <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="markAllAsRead" class="inline-flex items-center gap-1.5">
                    <x-icon name="check" class="h-4 w-4 text-muted-foreground" />
                    <span>تحديد الكل كمقروء</span>
                </span>
                <span wire:loading.inline-flex wire:target="markAllAsRead" class="inline-flex items-center gap-1.5">
                    <x-ui.spinner class="h-4 w-4" />
                    <span>جار التحديث...</span>
                </span>
            </x-ui.button>
        @endif
    </div>

    <div class="flex flex-wrap items-center gap-2">
        @foreach (['all' => 'الكل', 'unread' => 'غير المقروءة', 'read' => 'المقروءة', 'trash' => 'المحذوفات'] as $value => $label)
            <button type="button" wire:click="setFilter('{{ $value }}')"
                class="rounded-xl border px-4 py-2 text-sm font-semibold {{ $filter === $value ? 'border-primary bg-primary text-primary-foreground' : 'border-border bg-surface text-foreground' }}">
                {{ $label }}
            </button>
        @endforeach
        <button type="button" @click="openConfirm('{{ $filter === 'trash' ? 'trash' : 'all' }}')"
            class="rounded-xl border border-border px-4 py-2 text-sm font-semibold text-muted-foreground">
            {{ $filter === 'trash' ? 'تفريغ المحذوفات' : 'حذف الكل' }}
        </button>
    </div>

    <div class="overflow-hidden rounded-2xl border border-border bg-surface divide-y divide-border">
        @forelse ($this->notifications as $notification)
            @php
                $data = is_array($notification->data) ? $notification->data : [];
                $title = $data['title'] ?? 'إشعار';
                $message = $data['message'] ?? '';
                $icon = $data['icon'] ?? 'bell';
                $tone = $data['tone'] ?? 'info';
                $time = $notification->created_at?->locale('ar')->diffForHumans();
                $unread = $notification->unread();
                $hasDestination = \App\Notifications\NotificationDestination::resolve($data, $currentUser, $notificationGuard) !== null;
            @endphp
            <div
                wire:key="notification-{{ $notification->id }}"
                @class([
                    'flex flex-col gap-3 p-4 transition-colors hover:bg-muted/40 sm:flex-row sm:items-start sm:justify-between',
                    'bg-primary/[0.03]' => $unread,
                ])
            >
                <div class="flex min-w-0 flex-1 items-start gap-3.5">
                    <span class="mt-0.5 grid h-9 w-9 shrink-0 place-items-center rounded-xl border {{ $tones[$tone] ?? $tones['neutral'] }}" aria-hidden="true">
                        <x-icon :name="$icon" class="h-4 w-4" />
                    </span>

                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <h3 class="text-sm font-semibold text-foreground">{{ $title }}</h3>
                            @if ($unread)
                                <span class="inline-block h-2 w-2 shrink-0 rounded-full bg-accent" aria-label="غير مقروء"></span>
                            @endif
                        </div>

                        @if ($message !== '')
                            <p class="mt-1 text-xs leading-5 text-muted-foreground">{{ $message }}</p>
                        @endif

                        <x-notification-meta :notification="$notification" />
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2 sm:self-center">
                    @if ($filter === 'trash')
                        <button type="button" @click="openConfirm('restore', '{{ $notification->id }}')"
                            class="rounded-lg border border-border px-3 py-2 text-xs font-semibold text-primary">استعادة</button>
                        <button type="button" @click="openConfirm('force', '{{ $notification->id }}')" class="rounded-lg border border-border px-3 py-2 text-xs font-semibold text-destructive">حذف نهائي</button>
                    @else
                        <button type="button" @click="openConfirm('delete', '{{ $notification->id }}')" class="rounded-lg border border-border px-3 py-2 text-xs font-semibold text-muted-foreground">حذف</button>
                    @endif
                    @if ($filter !== 'trash' && $hasDestination)
                        <x-ui.button
                            :flat="true"
                            type="button"
                            variant="secondary"
                            size="sm"
                            wire:click="openNotification('{{ $notification->id }}')"
                            wire:target="openNotification('{{ $notification->id }}')"
                            wire:loading.attr="disabled"
                        >
                            <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="openNotification('{{ $notification->id }}')" class="inline-flex items-center gap-1.5">
                                <span>عرض التفاصيل</span>
                                <x-icon name="arrow-left" class="h-3.5 w-3.5" />
                            </span>
                            <span wire:loading.inline-flex wire:target="openNotification('{{ $notification->id }}')" class="inline-flex items-center gap-1.5">
                                <x-ui.spinner class="h-3.5 w-3.5" />
                                <span>جار الفتح...</span>
                            </span>
                        </x-ui.button>
                    @endif

                    @if ($filter !== 'trash' && $unread)
                        <button
                            type="button"
                            wire:click="markAsRead('{{ $notification->id }}')"
                            wire:target="markAsRead('{{ $notification->id }}')"
                            wire:loading.attr="disabled"
                            title="تحديد كمقروء"
                            aria-label="تحديد كمقروء"
                            class="grid h-8 w-8 place-items-center rounded-lg border border-border bg-surface text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:opacity-50"
                        >
                            <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="markAsRead('{{ $notification->id }}')" class="inline-flex">
                                <x-icon name="check" class="h-3.5 w-3.5" />
                            </span>
                            <span wire:loading.inline-flex wire:target="markAsRead('{{ $notification->id }}')" class="inline-flex">
                                <x-ui.spinner class="h-3.5 w-3.5" />
                            </span>
                        </button>
                    @endif
                </div>
            </div>
        @empty
            <x-ui.empty-state
                class="m-4"
                icon="bell-off"
                :title="match ($filter) {
                    'trash' => 'لا توجد إشعارات محذوفة',
                    'read' => 'لا توجد إشعارات مقروءة',
                    'unread' => 'لا توجد إشعارات غير مقروءة',
                    default => 'لا توجد إشعارات حتى الآن',
                }"
            />
        @endforelse

        @if ($this->notifications->hasPages())
            {{ $this->notifications->links('vendor.pagination.dashboard') }}
        @endif
    </div>

    <x-dashboard.confirmation-dialog :title-id="'notification-confirm-title'">
        <h3 id="notification-confirm-title" class="text-base font-bold text-foreground"
            x-text="confirm.action === 'restore' ? 'تأكيد استعادة الإشعار' : confirm.action === 'force' || confirm.action === 'trash' ? 'تأكيد الحذف النهائي' : 'تأكيد الحذف'"></h3>
        <p class="mt-2 text-xs leading-5 text-muted-foreground" x-text="confirm.action === 'restore' ? 'سيعاد الإشعار إلى القائمة.' : confirm.action === 'force' ? 'سيحذف هذا الإشعار نهائيا ولا يمكن استعادته.' : confirm.action === 'trash' ? 'ستحذف جميع إشعارات سلة المحذوفات نهائيا ولا يمكن استعادتها.' : confirm.action === 'all' ? 'ستنقل جميع إشعاراتك إلى سلة المحذوفات.' : 'سينقل هذا الإشعار إلى سلة المحذوفات.'"></p>

        <x-slot:actions>
            <x-ui.button :flat="true" type="button" variant="secondary" size="md" @click="closeConfirm()" x-bind:disabled="confirm.processing">إلغاء</x-ui.button>
            <x-ui.button :flat="true" type="button" variant="danger" size="md" x-show="confirm.action !== 'restore'" @click="confirmAction()" x-bind:disabled="confirm.processing">
                <span x-show="!confirm.processing" class="inline-flex items-center gap-2"><x-icon name="trash" class="h-4 w-4" /> تأكيد الحذف</span>
                <span x-show="confirm.processing" class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /> جار الحذف...</span>
            </x-ui.button>
            <x-ui.button :flat="true" type="button" size="md" x-show="confirm.action === 'restore'" @click="confirmAction()" x-bind:disabled="confirm.processing">
                <span x-show="!confirm.processing" class="inline-flex items-center gap-2"><x-icon name="rotate-ccw" class="h-4 w-4" /> تأكيد الاستعادة</span>
                <span x-show="confirm.processing" class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /> جار الاستعادة...</span>
            </x-ui.button>
        </x-slot:actions>
    </x-dashboard.confirmation-dialog>
</div>
