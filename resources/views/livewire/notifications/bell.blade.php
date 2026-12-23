@php
    $tones = [
        'success' => 'bg-success/10 text-success',
        'info' => 'bg-info/10 text-info',
        'warning' => 'bg-warning/10 text-warning',
        'danger' => 'bg-destructive/10 text-destructive',
        'destructive' => 'bg-destructive/10 text-destructive',
        'neutral' => 'bg-muted text-muted-foreground',
    ];

    $buttonClass = $variant === 'compact'
        ? 'relative grid h-9 w-9 place-items-center rounded-lg border border-border bg-surface text-muted-foreground transition-colors hover:bg-muted hover:text-foreground'
        : 'relative grid h-10 w-10 place-items-center rounded-xl border border-border bg-surface text-muted-foreground transition-colors hover:bg-muted hover:text-foreground';
@endphp

<div
    x-data="{ open: false }"
    @keydown.escape.window="open = false"
    class="relative"
>
    <button
        type="button"
        @click="open = !open"
        class="{{ $buttonClass }}"
        aria-label="الإشعارات"
        aria-haspopup="menu"
        :aria-expanded="open ? 'true' : 'false'"
    >
        <x-icon name="bell" class="h-4 w-4" />

        @if ($unreadCount > 0)
            <span class="absolute -end-1 -top-1 grid h-5 min-w-5 place-items-center rounded-full border-2 border-background bg-accent px-1 text-[10px] font-bold text-accent-foreground" aria-label="{{ $unreadCount }} إشعارات غير مقروءة">
                {{ $unreadCount > 99 ? '99+' : $unreadCount }}
            </span>
        @endif
    </button>

    <div
        x-show="open"
        x-cloak
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 -translate-y-1"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 -translate-y-1"
        @click.outside="open = false"
        role="menu"
        aria-label="قائمة الإشعارات"
        class="dropdown-surface absolute end-0 top-full z-50 mt-2 w-[min(22rem,calc(100vw-2rem))] overflow-hidden rounded-2xl bg-surface"
    >
        <div class="flex items-center justify-between gap-3 border-b border-border px-4 py-3">
            <div>
                <p class="text-sm font-bold text-foreground">الإشعارات</p>
                <p class="text-[11px] text-muted-foreground">{{ $unreadCount }} غير مقروءة</p>
            </div>
            @if ($unreadCount > 0)
                <span class="rounded-full bg-accent/20 px-2 py-0.5 text-[10px] font-semibold text-accent-foreground">جديد</span>
            @endif
        </div>

        <ul class="ui-scrollbar max-h-[22rem] overflow-y-auto">
            @forelse ($recent as $notification)
                @php
                    $data = $notification->data;
                    $title = $data['title'] ?? 'إشعار';
                    $message = $data['message'] ?? '';
                    $icon = $data['icon'] ?? 'bell';
                    $tone = $data['tone'] ?? 'info';
                    $time = $notification->created_at?->locale('ar')->diffForHumans();
                    $unread = $notification->unread();
                @endphp
                <li>
                    <button
                        type="button"
                        wire:click="openNotification('{{ $notification->id }}')"
                        @click="open = false"
                        role="menuitem"
                        @class([
                            'flex w-full items-start gap-3 px-4 py-3 text-start transition-colors hover:bg-muted/60',
                            'bg-primary/5' => $unread,
                        ])
                    >
                        <span class="mt-0.5 grid h-9 w-9 shrink-0 place-items-center rounded-xl {{ $tones[$tone] ?? $tones['neutral'] }}">
                            <x-icon :name="$icon" class="h-4 w-4" />
                        </span>

                        <span class="min-w-0 flex-1">
                            <span class="flex items-start justify-between gap-2">
                                <span class="text-sm font-semibold leading-snug text-foreground">{{ $title }}</span>
                                @if ($unread)
                                    <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-accent" aria-label="غير مقروء"></span>
                                @endif
                            </span>
                            @if ($message)
                                <span class="mt-0.5 block text-xs leading-5 text-muted-foreground">{{ $message }}</span>
                            @endif
                            <x-notification-meta :notification="$notification" />
                        </span>
                    </button>
                </li>
            @empty
                <li class="px-4 py-8 text-center">
                    <span class="mx-auto grid h-10 w-10 place-items-center rounded-full bg-muted text-muted-foreground">
                        <x-icon name="bell-off" class="h-5 w-5" />
                    </span>
                    <p class="mt-2 text-xs font-medium text-muted-foreground">لا توجد إشعارات حاليا</p>
                </li>
            @endforelse
        </ul>

        <div class="border-t border-border p-1.5">
            <a
                href="{{ route($indexRoute) }}"
                wire:navigate
                @click="open = false"
                class="flex items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-semibold text-link transition-colors hover:bg-muted"
            >
                <span>عرض جميع الإشعارات</span>
                <x-icon name="arrow-left" class="h-3.5 w-3.5" />
            </a>
        </div>
    </div>
</div>
