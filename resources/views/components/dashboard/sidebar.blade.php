@php
    $sections = config('dashboard-navigation', []);
    $currentRoute = (string) (request()->route()?->getName() ?? '');
    $allItems = collect($sections)->flatMap(fn (array $section): array => $section['items'] ?? []);

    $activeRoute = null;

    foreach ($allItems as $candidate) {
        $patterns = $candidate['active'] ?? [$candidate['route']];

        if (request()->routeIs(...$patterns)) {
            $activeRoute = $candidate['route'];
            break;
        }
    }

    if ($activeRoute === null && $currentRoute !== '') {
        $bestLength = 0;

        foreach ($allItems as $candidate) {
            $candidateRoute = (string) $candidate['route'];
            $isIndex = str_ends_with($candidateRoute, '.index');
            $prefix = $isIndex
                ? \Illuminate\Support\Str::beforeLast($candidateRoute, '.index')
                : $candidateRoute;

            if ($prefix === 'dashboard' || $prefix === '') {
                continue;
            }

            if (str_starts_with($currentRoute, $prefix.'.') && strlen($prefix) > $bestLength) {
                $bestLength = strlen($prefix);
                $activeRoute = $candidateRoute;
            }
        }
    }

    $unreadNotificationsCount = auth('admin')->user()?->unreadNotifications()->count() ?? 0;
@endphp

<div
    x-show="drawer"
    x-cloak
    x-transition:enter="transition-opacity duration-200"
    x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100"
    x-transition:leave="transition-opacity duration-150"
    x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0"
    @click="drawer = false"
    class="fixed inset-0 z-40 bg-black/50 backdrop-blur-sm lg:hidden"
    aria-hidden="true"
></div>

<aside
    data-dashboard-sidebar
    id="dashboard-sidebar"
    x-data="{ tipLabel: '', tipTop: 0, tipVisible: false }"
    x-show="drawer"
    x-cloak
    x-transition:enter="transition ease-out duration-200"
    x-transition:enter-start="ltr:-translate-x-full rtl:translate-x-full opacity-0"
    x-transition:enter-end="translate-x-0 opacity-100"
    x-transition:leave="transition ease-in duration-150"
    x-transition:leave-start="translate-x-0 opacity-100"
    x-transition:leave-end="ltr:-translate-x-full rtl:translate-x-full opacity-0"
    :class="sidebarOpen ? 'lg:w-72' : 'lg:w-20'"
    class="sidebar-ambient fixed inset-y-0 start-0 z-50 flex w-72 shrink-0 flex-col text-white transition-[width] duration-200 lg:sticky lg:top-0 lg:bottom-auto lg:z-30 lg:h-screen"
    aria-label="التنقل الإداري"
>
    <div class="flex h-16 shrink-0 items-center gap-1.5 px-2" :class="sidebarOpen ? '' : 'lg:justify-center lg:gap-0 lg:px-2'">

        <button
            type="button"
            @click="toggleSidebarForViewport()"
            :aria-expanded="(drawer || sidebarOpen) ? 'true' : 'false'"
            :aria-label="(drawer || sidebarOpen) ? 'طي القائمة الجانبية' : 'توسيع القائمة الجانبية'"
            :title="(drawer || sidebarOpen) ? 'طي القائمة الجانبية' : 'توسيع القائمة الجانبية'"
            aria-controls="dashboard-sidebar"
            class="flex h-12 min-w-0 flex-1 items-center gap-2.5 rounded-xl px-2 text-start transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sidebar-accent"
            :class="sidebarOpen ? '' : 'lg:w-12 lg:flex-none lg:justify-center lg:px-0'"
        >
            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-white/10 text-sidebar-accent transition-colors hover:bg-white/[0.14]">
                <svg class="h-[22px] w-[22px]" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <rect x="3" y="6" width="18" height="12" rx="3" stroke="currentColor" stroke-width="1.8" />
                    <path d="M3 10h18" stroke="currentColor" stroke-width="1.8" />
                    <circle cx="17" cy="15" r="1.4" fill="white" />
                </svg>
            </span>

            <span class="min-w-0" :class="sidebarOpen ? '' : 'lg:hidden'">
                <span class="block truncate text-[15px] font-bold leading-tight tracking-tight text-white">Payment Flow</span>
                <span class="block truncate text-[10px] font-medium leading-tight text-white/60">لوحة التحكم</span>
            </span>
        </button>

        <button
            type="button"
            x-show="sidebarOpen || drawer"
            x-cloak
            @click="toggleSidebarForViewport()"
            :aria-expanded="(drawer || sidebarOpen) ? 'true' : 'false'"
            aria-label="طي القائمة الجانبية"
            title="طي القائمة الجانبية"
            aria-controls="dashboard-sidebar"
            class="grid h-10 w-10 shrink-0 place-items-center rounded-lg text-white/65 transition-colors hover:bg-white/[0.07] hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sidebar-accent"
        >
            <x-icon name="chevron-right" class="h-[18px] w-[18px]" />
        </button>

    </div>

    <nav
        class="ui-scrollbar-hidden min-h-0 flex-1 scroll-smooth overflow-y-auto overscroll-contain px-2.5 py-3"
        :class="sidebarOpen ? '' : 'lg:px-2'"
        aria-label="روابط لوحة التحكم"
    >
        @foreach ($sections as $section)
            <div class="mt-4 first:mt-0" :class="sidebarOpen ? '' : 'lg:mt-2.5'">
                <div class="mb-1.5 flex items-center px-2.5" :class="sidebarOpen ? '' : 'lg:hidden'">
                    <span class="text-[11px] font-semibold tracking-wide text-white/60">
                        {{ $section['label'] }}
                    </span>
                </div>

                <ul class="space-y-1">
                    @foreach ($section['items'] as $item)
                        @php
                            $isActive = $activeRoute === $item['route'];
                            $navigate = $item['navigate'] ?? true;
                            $isNotifications = $item['route'] === 'dashboard.notifications.index';
                        @endphp

                        <li
                            @if ($isNotifications)
                                x-data="{ unreadCount: {{ $unreadNotificationsCount }} }"
                                @notifications-updated.window="if ($event.detail && typeof $event.detail.count === 'number') { unreadCount = $event.detail.count; }"
                            @endif
                        >
                            <a
                                href="{{ route($item['route']) }}"
                                @if ($navigate) wire:navigate @endif
                                @if ($isActive) aria-current="page" @endif
                                data-nav-label="{{ $item['label'] }}"
                                @click="if (drawer) { drawer = false; }"
                                @mouseenter="if (!sidebarOpen && !drawer) { tipLabel = $el.dataset.navLabel; tipTop = $el.getBoundingClientRect().top + $el.offsetHeight / 2; tipVisible = true; }"
                                @mouseleave="tipVisible = false"
                                @focus="if (!sidebarOpen && !drawer) { tipLabel = $el.dataset.navLabel; tipTop = $el.getBoundingClientRect().top + $el.offsetHeight / 2; tipVisible = true; }"
                                @blur="tipVisible = false"
                                @class([
                                    'group relative flex min-h-[42px] items-center gap-2.5 rounded-xl px-3 py-2 text-sm transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sidebar-accent',
                                    'bg-white/10 font-semibold text-white' => $isActive,
                                    'text-white/75 hover:bg-white/[0.06] hover:text-white' => ! $isActive,
                                ])
                                x-bind:class="sidebarOpen ? '' : 'lg:mx-auto lg:h-11 lg:w-11 lg:min-h-0 lg:flex-none lg:justify-center lg:px-0'"
                            >
                                <x-icon :name="$item['icon']" class="h-[18px] w-[18px] shrink-0 text-sidebar-accent transition-transform duration-200 group-hover:scale-105" />
                                <span class="min-w-0 flex-1 truncate" :class="sidebarOpen ? '' : 'lg:hidden'">{{ $item['label'] }}</span>
                                @if ($isNotifications)
                                    <span
                                        x-show="unreadCount > 0"
                                        x-cloak
                                        x-text="unreadCount > 99 ? '99+' : unreadCount"
                                        :class="sidebarOpen ? '' : 'lg:hidden'"
                                        class="ms-auto grid h-5 min-w-5 shrink-0 place-items-center rounded-full bg-sidebar-accent px-1.5 text-[10px] font-bold text-accent-foreground"
                                    ></span>
                                    <span
                                        x-show="unreadCount > 0 && !sidebarOpen && !drawer"
                                        x-cloak
                                        class="hidden h-2 w-2 rounded-full bg-sidebar-accent lg:block lg:absolute lg:end-2 lg:top-2"
                                        aria-hidden="true"
                                    ></span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </nav>

    <div
        x-show="tipVisible && !sidebarOpen && !drawer"
        x-cloak
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="dropdown-surface collapse-tip pointer-events-none fixed z-[60] -translate-y-1/2 rounded-lg bg-surface px-2.5 py-1.5 text-xs font-semibold text-foreground"
        :style="`inset-inline-start: 5.5rem; top: ${tipTop}px;`"
        x-text="tipLabel"
        role="tooltip"
    ></div>
    
</aside>
