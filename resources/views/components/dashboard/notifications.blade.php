@php
    $notifications = [
        [
            'icon' => 'check-circle',
            'tone' => 'success',
            'title' => 'تم تأكيد دفعة جديدة',
            'message' => 'اكتملت عملية دفع للطلب PF-2026-1042 بمبلغ 249.00 دولار.',
            'time' => 'قبل 5 دقائق',
            'unread' => true,
        ],
        [
            'icon' => 'rotate-ccw',
            'tone' => 'info',
            'title' => 'اكتمل طلب استرداد',
            'message' => 'تمت معالجة الاسترداد REF-2026-031 بنجاح.',
            'time' => 'قبل 22 دقيقة',
            'unread' => true,
        ],
        [
            'icon' => 'alert-circle',
            'tone' => 'warning',
            'title' => 'محاولة دفع بحاجة إلى مراجعة',
            'message' => 'الطلب PF-2026-1038 بانتظار تأكيد من مزود الدفع.',
            'time' => 'قبل ساعة',
            'unread' => false,
        ],
        [
            'icon' => 'user-plus',
            'tone' => 'neutral',
            'title' => 'عميل جديد',
            'message' => 'تمت إضافة حساب عميل جديد إلى المنصة.',
            'time' => 'أمس',
            'unread' => false,
        ],
    ];

    $unreadCount = collect($notifications)->where('unread', true)->count();

    $tones = [
        'success' => 'bg-success/10 text-success',
        'info' => 'bg-info/10 text-info',
        'warning' => 'bg-warning/10 text-warning',
        'neutral' => 'bg-muted text-muted-foreground',
    ];
@endphp

<div
    x-data="{ open: false }"
    @keydown.escape="open = false"
    class="relative"
>
    <button
        type="button"
        @click="open = !open"
        class="relative grid h-10 w-10 place-items-center rounded-xl border border-border bg-surface text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
        aria-label="الإشعارات"
        aria-haspopup="menu"
        :aria-expanded="open ? 'true' : 'false'"
        aria-controls="notifications-menu"
    >
        <x-icon name="bell" class="h-[18px] w-[18px]" />

        @if ($unreadCount > 0)
            <span class="absolute -end-1 -top-1 grid h-5 min-w-5 place-items-center rounded-full border-2 border-background bg-accent px-1 text-[10px] font-bold text-accent-foreground" aria-label="{{ $unreadCount }} إشعارات غير مقروءة">
                {{ $unreadCount }}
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
        id="notifications-menu"
        role="menu"
        aria-label="قائمة الإشعارات"
        class="dropdown-surface absolute end-0 top-full z-50 mt-2 w-[min(22rem,calc(100vw-2rem))] overflow-hidden rounded-2xl bg-surface"
    >
        <div class="flex items-center justify-between gap-3 border-b border-border px-4 py-3">
            <div>
                <p class="text-sm font-bold text-foreground">الإشعارات</p>
                <p class="text-[11px] text-muted-foreground">{{ $unreadCount }} غير مقروءة</p>
            </div>
            <span class="rounded-full bg-primary/10 px-2 py-0.5 text-[10px] font-semibold text-primary">عرض تجريبي</span>
        </div>

        <ul class="ui-scrollbar max-h-[24rem] overflow-y-auto">
            @foreach ($notifications as $notification)
                <li>
                    <a
                        href="#"
                        @click.prevent="open = false"
                        role="menuitem"
                        @class([
                            'flex items-start gap-3 px-4 py-3 transition-colors hover:bg-muted/60',
                            'bg-primary/5' => $notification['unread'],
                        ])
                    >
                        <span class="mt-0.5 grid h-9 w-9 shrink-0 place-items-center rounded-xl {{ $tones[$notification['tone']] ?? $tones['neutral'] }}">
                            <x-icon :name="$notification['icon']" class="h-4 w-4" />
                        </span>

                        <span class="min-w-0 flex-1">
                            <span class="flex items-start justify-between gap-2">
                                <span class="text-sm font-semibold leading-6 text-foreground">{{ $notification['title'] }}</span>
                                @if ($notification['unread'])
                                    <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-accent" aria-label="غير مقروء"></span>
                                @endif
                            </span>
                            <span class="mt-0.5 block text-xs leading-5 text-muted-foreground">{{ $notification['message'] }}</span>
                            <span class="mt-1 block text-[11px] text-muted-foreground/80">{{ $notification['time'] }}</span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>

        <div class="border-t border-border p-1.5">
            <a
                href="#"
                @click.prevent="open = false"
                class="flex items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-xs font-semibold text-link transition-colors hover:bg-muted"
            >
                <span>عرض جميع الإشعارات</span>
                <x-icon name="arrow-left" class="h-3.5 w-3.5" />
            </a>
        </div>
    </div>
</div>
