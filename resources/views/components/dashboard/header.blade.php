@php
    $today = now()->locale('ar')->translatedFormat('l، j F Y');
    $time = now()->locale('ar')->translatedFormat('g:i A');

    $searchDestinations = collect(config('dashboard-navigation', []))
        ->flatMap(fn ($section) => collect($section['items'] ?? [])->map(fn ($item) => [
            'label' => $item['label'],
            'group' => $section['label'] ?? '',
            'route' => $item['route'],
            'url' => route($item['route']),
        ]))
        ->values()
        ->all();
@endphp

<header
    x-data="dashboardSearch({{ Illuminate\Support\Js::from($searchDestinations) }})"
    @keydown.escape.window="searchOpen = false; dateOpen = false; closeSearch()"
    class="dashboard-header sticky top-0 z-30"
>

    <div class="mx-auto flex h-16 w-full max-w-7xl items-center gap-2 px-4 sm:gap-3 sm:px-6 lg:px-8">

        <div class="relative hidden w-80 shrink-0 xl:block" @click.outside="closeSearch()">
            <div class="pointer-events-none absolute inset-y-0 start-3 flex items-center text-muted-foreground" aria-hidden="true">
                <x-icon name="search" class="h-4 w-4" />
            </div>

            <input
                id="dashboard_search"
                x-ref="desktopSearch"
                x-model="query"
                @focus="openSearch()"
                @input="onQueryChange($event.target.value)"
                @keydown.arrow-down.prevent="move(1)"
                @keydown.arrow-up.prevent="move(-1)"
                @keydown.enter.prevent="if (open) selectActive()"
                @keydown.escape.prevent.stop="closeSearch()"
                type="text"
                name="dashboard_search"
                inputmode="search"
                autocomplete="off"
                spellcheck="false"
                role="combobox"
                aria-label="بحث سريع في لوحة التحكم"
                aria-autocomplete="list"
                aria-controls="dashboard-search-desktop-listbox"
                :aria-expanded="open ? 'true' : 'false'"
                :aria-activedescendant="open && activeIndex >= 0 ? 'dashboard-search-desktop-result-' + activeIndex : null"
                placeholder="ابحث عن صفحة أو قسم..."
                class="h-10 w-full rounded-xl border border-input bg-surface/75 pe-10 ps-9 text-[13px] font-medium text-foreground transition-colors placeholder:text-muted-foreground/75 focus:border-ring focus:bg-surface focus:outline-2 focus:outline-primary/30 focus:outline-offset-0"
            >

            <button
                type="button"
                x-show="query !== ''"
                x-cloak
                @mousedown.prevent
                @click="clearSearch()"
                class="absolute end-1.5 top-1/2 grid h-7 w-7 -translate-y-1/2 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                aria-label="مسح البحث"
            >
                <x-icon name="x" class="h-3.5 w-3.5" />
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
                id="dashboard-search-desktop-listbox"
                role="listbox"
                aria-label="وجهات البحث السريع"
                class="dropdown-surface absolute inset-x-0 top-full z-50 mt-2 overflow-hidden rounded-2xl bg-surface"
            >
                <div class="flex items-center justify-between gap-2 border-b border-border px-3.5 py-2">
                    <span class="text-[10px] font-semibold tracking-wide text-muted-foreground">انتقال سريع</span>
                    <span class="text-[10px] text-muted-foreground/80" x-show="filteredDestinations.length > 0" x-text="filteredDestinations.length + ' نتيجة'"></span>
                </div>

                <div x-show="filteredDestinations.length > 0" class="ui-scrollbar max-h-80 overflow-y-auto p-1.5">
                    <ul class="space-y-0.5">
                        <template x-for="(result, index) in filteredDestinations" :key="result.route">
                            <li role="presentation">
                                <a
                                    :href="result.url"
                                    role="option"
                                    :id="'dashboard-search-desktop-result-' + index"
                                    :aria-selected="activeIndex === index ? 'true' : 'false'"
                                    @mouseenter="activeIndex = index"
                                    @click.prevent="goTo(result)"
                                    :class="activeIndex === index ? 'bg-primary/10 text-foreground' : 'text-muted-foreground hover:bg-muted/70 hover:text-foreground'"
                                    class="group flex items-center justify-between gap-3 rounded-xl px-3 py-2 text-sm transition-colors"
                                >
                                    <span class="min-w-0">
                                        <span class="block truncate text-[13px] font-semibold text-foreground" x-text="result.label"></span>
                                        <span class="mt-0.5 block truncate text-[10px] font-medium text-muted-foreground" x-text="result.group"></span>
                                    </span>
                                    <x-icon
                                        name="arrow-left"
                                        class="h-3.5 w-3.5 shrink-0 transition-opacity"
                                        x-bind:class="activeIndex === index ? 'text-primary opacity-100' : 'text-muted-foreground opacity-0 group-hover:opacity-70'"
                                    />
                                </a>
                            </li>
                        </template>
                    </ul>
                </div>

                <div x-show="filteredDestinations.length === 0" class="px-4 py-7 text-center" aria-live="polite">
                    <span class="mx-auto grid h-10 w-10 place-items-center rounded-xl bg-muted text-muted-foreground" aria-hidden="true">
                        <x-icon name="search" class="h-4 w-4" />
                    </span>
                    <p class="mt-3 text-sm font-semibold text-foreground">لا توجد نتائج مطابقة</p>
                    <p class="mt-1 text-xs leading-5 text-muted-foreground">جرّب البحث باسم قسم أو صفحة أخرى.</p>
                </div>

                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-border px-3.5 py-2 text-[10px] text-muted-foreground">
                    <span class="inline-flex items-center gap-1"><kbd class="rounded bg-muted px-1 font-sans">&uarr;</kbd><kbd class="rounded bg-muted px-1 font-sans">&darr;</kbd> للتنقل</span>
                    <span class="inline-flex items-center gap-1"><kbd class="rounded bg-muted px-1 font-sans">Enter</kbd> للفتح</span>
                    <span class="inline-flex items-center gap-1"><kbd class="rounded bg-muted px-1 font-sans">Esc</kbd> للإغلاق</span>
                </div>
            </div>
        </div>

        <button
            type="button"
            @click="drawer = true"
            class="grid h-10 w-10 shrink-0 place-items-center rounded-xl border border-border bg-surface text-muted-foreground transition-colors hover:bg-muted hover:text-foreground lg:hidden"
            aria-label="فتح القائمة الجانبية"
            aria-controls="dashboard-sidebar"
            :aria-expanded="drawer ? 'true' : 'false'"
        >
            <x-icon name="menu" class="h-5 w-5" />
        </button>

        <div class="flex-1"></div>

        <div class="flex shrink-0 items-center gap-1.5">

            <button
                type="button"
                @click="searchOpen = !searchOpen; if (searchOpen) { $nextTick(() => $refs.mobileSearch?.focus()); } else { closeSearch(); }"
                class="grid h-10 w-10 place-items-center rounded-xl border border-border bg-surface text-muted-foreground transition-colors hover:bg-muted hover:text-foreground xl:hidden"
                aria-label="بحث"
                aria-controls="dashboard-search-mobile-panel"
                :aria-expanded="searchOpen ? 'true' : 'false'"
            >
                <x-icon name="search" class="h-[18px] w-[18px]" />
            </button>

            <div class="relative" @click.outside="dateOpen = false">
                <button
                    type="button"
                    @click="dateOpen = !dateOpen"
                    class="grid h-10 w-10 place-items-center rounded-xl border border-border bg-surface text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                    aria-label="عرض تاريخ اليوم"
                    aria-haspopup="dialog"
                    :aria-expanded="dateOpen ? 'true' : 'false'"
                    aria-controls="date-popover"
                >
                    <x-icon name="calendar" class="h-[18px] w-[18px]" />
                </button>

                <div
                    x-show="dateOpen"
                    x-cloak
                    x-transition:enter="transition ease-out duration-150"
                    x-transition:enter-start="opacity-0 -translate-y-1"
                    x-transition:enter-end="opacity-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-100"
                    x-transition:leave-start="opacity-100 translate-y-0"
                    x-transition:leave-end="opacity-0 -translate-y-1"
                    id="date-popover"
                    role="dialog"
                    aria-label="تفاصيل التاريخ"
                    class="dropdown-surface absolute end-0 top-full z-50 mt-2 w-64 rounded-2xl bg-surface p-4"
                >
                    <div class="flex items-start gap-3">
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary" aria-hidden="true">
                            <x-icon name="calendar-days" class="h-5 w-5" />
                        </span>
                        <div class="min-w-0">
                            <p class="text-[11px] font-medium text-muted-foreground">تاريخ اليوم</p>
                            <p class="mt-0.5 text-sm font-bold leading-6 text-foreground">{{ $today }}</p>
                        </div>
                    </div>

                    <div class="mt-3 flex items-center justify-between gap-3 rounded-xl border border-border bg-background/60 px-3 py-2">
                        <span class="flex items-center gap-1.5 text-[11px] text-muted-foreground">
                            <x-icon name="clock" class="h-3.5 w-3.5 text-sidebar-accent" />
                            الوقت الحالي
                        </span>
                        <span class="text-xs font-semibold text-foreground">{{ $time }}</span>
                    </div>
                </div>
            </div>

            <x-dashboard.notifications />
            <x-theme.theme-toggle variant="icon" />
            <x-dashboard.profile-menu />

        </div>

    </div>

    <div
        x-show="searchOpen"
        x-cloak
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 -translate-y-1"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 -translate-y-1"
        id="dashboard-search-mobile-panel"
        class="mx-auto w-full max-w-7xl px-4 pb-4 pt-3 sm:px-6 lg:px-8 xl:hidden"
    >
        <div class="relative" @click.outside="closeSearch()">
            <div class="pointer-events-none absolute inset-y-0 start-3 flex items-center text-muted-foreground" aria-hidden="true">
                <x-icon name="search" class="h-4 w-4" />
            </div>

            <input
                id="dashboard_search_mobile"
                x-ref="mobileSearch"
                x-model="query"
                @focus="openSearch()"
                @input="onQueryChange($event.target.value)"
                @keydown.arrow-down.prevent="move(1)"
                @keydown.arrow-up.prevent="move(-1)"
                @keydown.enter.prevent="if (open) selectActive()"
                @keydown.escape.prevent.stop="closeSearch()"
                type="text"
                name="dashboard_search_mobile"
                inputmode="search"
                autocomplete="off"
                spellcheck="false"
                role="combobox"
                aria-label="بحث سريع في لوحة التحكم"
                aria-autocomplete="list"
                aria-controls="dashboard-search-mobile-listbox"
                :aria-expanded="open ? 'true' : 'false'"
                :aria-activedescendant="open && activeIndex >= 0 ? 'dashboard-search-mobile-result-' + activeIndex : null"
                placeholder="ابحث عن صفحة أو قسم..."
                class="h-10 w-full rounded-xl border border-input bg-surface/75 pe-10 ps-9 text-[13px] font-medium text-foreground transition-colors placeholder:text-muted-foreground/75 focus:border-ring focus:bg-surface focus:outline-2 focus:outline-primary/30 focus:outline-offset-0"
            >

            <button
                type="button"
                x-show="query !== ''"
                x-cloak
                @mousedown.prevent
                @click="clearSearch()"
                class="absolute end-1.5 top-1/2 grid h-7 w-7 -translate-y-1/2 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                aria-label="مسح البحث"
            >
                <x-icon name="x" class="h-3.5 w-3.5" />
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
                id="dashboard-search-mobile-listbox"
                role="listbox"
                aria-label="وجهات البحث السريع"
                class="dropdown-surface absolute inset-x-0 top-full z-50 mt-2 overflow-hidden rounded-2xl bg-surface"
            >
                <div class="flex items-center justify-between gap-2 border-b border-border px-3.5 py-2">
                    <span class="text-[10px] font-semibold tracking-wide text-muted-foreground">انتقال سريع</span>
                    <span class="text-[10px] text-muted-foreground/80" x-show="filteredDestinations.length > 0" x-text="filteredDestinations.length + ' نتيجة'"></span>
                </div>

                <div x-show="filteredDestinations.length > 0" class="ui-scrollbar max-h-72 overflow-y-auto p-1.5">
                    <ul class="space-y-0.5">
                        <template x-for="(result, index) in filteredDestinations" :key="result.route">
                            <li role="presentation">
                                <a
                                    :href="result.url"
                                    role="option"
                                    :id="'dashboard-search-mobile-result-' + index"
                                    :aria-selected="activeIndex === index ? 'true' : 'false'"
                                    @mouseenter="activeIndex = index"
                                    @click.prevent="goTo(result)"
                                    :class="activeIndex === index ? 'bg-primary/10 text-foreground' : 'text-muted-foreground hover:bg-muted/70 hover:text-foreground'"
                                    class="group flex items-center justify-between gap-3 rounded-xl px-3 py-2 text-sm transition-colors"
                                >
                                    <span class="min-w-0">
                                        <span class="block truncate text-[13px] font-semibold text-foreground" x-text="result.label"></span>
                                        <span class="mt-0.5 block truncate text-[10px] font-medium text-muted-foreground" x-text="result.group"></span>
                                    </span>
                                    <x-icon
                                        name="arrow-left"
                                        class="h-3.5 w-3.5 shrink-0 transition-opacity"
                                        x-bind:class="activeIndex === index ? 'text-primary opacity-100' : 'text-muted-foreground opacity-0 group-hover:opacity-70'"
                                    />
                                </a>
                            </li>
                        </template>
                    </ul>
                </div>

                <div x-show="filteredDestinations.length === 0" class="px-4 py-6 text-center" aria-live="polite">
                    <span class="mx-auto grid h-10 w-10 place-items-center rounded-xl bg-muted text-muted-foreground" aria-hidden="true">
                        <x-icon name="search" class="h-4 w-4" />
                    </span>
                    <p class="mt-3 text-sm font-semibold text-foreground">لا توجد نتائج مطابقة</p>
                    <p class="mt-1 text-xs leading-5 text-muted-foreground">جرّب البحث باسم قسم أو صفحة أخرى.</p>
                </div>
            </div>
        </div>
    </div>

</header>
