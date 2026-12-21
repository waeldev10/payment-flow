@props(['variant' => 'segmented'])

@php
    $options = [
        'light' => ['label' => 'فاتح', 'icon' => 'sun'],
        'dark' => ['label' => 'داكن', 'icon' => 'moon'],
    ];
@endphp

@if ($variant === 'icon')
    <div
        x-data="{
            theme: 'light',
            toggle(origin) {
                const next = this.theme === 'dark' ? 'light' : 'dark';
                this.theme = next;
                window.__setTheme && window.__setTheme(next, origin);
                this.$dispatch('theme-changed', { theme: next });
            },
        }"
        x-init="theme = document.documentElement.classList.contains('dark') ? 'dark' : 'light'"
        x-on:theme-changed.window="theme = $event.detail.theme"
        x-on:storage.window="if ($event.key === 'theme' && window.__currentTheme) { theme = window.__currentTheme(); }"
        {{ $attributes->merge(['class' => 'relative']) }}
    >
        <button
            type="button"
            x-on:click="toggle($event.currentTarget)"
            class="group relative grid h-10 w-10 place-items-center rounded-xl border border-border bg-surface text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
            :aria-label="theme === 'dark' ? 'التبديل إلى المظهر الفاتح' : 'التبديل إلى المظهر الداكن'"
            :title="theme === 'dark' ? 'المظهر الفاتح' : 'المظهر الداكن'"
        >
            <span x-show="theme === 'light'" x-cloak class="transition-transform duration-300 group-hover:rotate-45">
                <x-icon name="sun" class="h-[18px] w-[18px]" />
            </span>
            <span x-show="theme === 'dark'" x-cloak class="transition-transform duration-300 group-hover:-rotate-12">
                <x-icon name="moon" class="h-[18px] w-[18px]" />
            </span>
        </button>
    </div>
@else
    <div
        x-data="{
            theme: 'light',
            setTheme(value, origin) {
                this.theme = value;
                window.__setTheme && window.__setTheme(value, origin);
                this.$dispatch('theme-changed', { theme: value });
            },
        }"
        x-init="theme = document.documentElement.classList.contains('dark') ? 'dark' : 'light'"
        x-on:theme-changed.window="theme = $event.detail.theme"
        x-on:storage.window="if ($event.key === 'theme' && window.__currentTheme) { theme = window.__currentTheme(); }"
        role="group"
        aria-label="اختيار المظهر"
        {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 rounded-full border border-border bg-surface p-1']) }}
    >
        @foreach ($options as $value => $option)
            <button
                type="button"
                x-on:click="setTheme('{{ $value }}', $event.currentTarget)"
                :aria-pressed="theme === '{{ $value }}' ? 'true' : 'false'"
                :class="theme === '{{ $value }}' ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:bg-muted hover:text-foreground'"
                class="inline-flex items-center justify-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-medium transition-colors"
            >
                <x-icon :name="$option['icon']" class="h-3.5 w-3.5" />
                <span>{{ $option['label'] }}</span>
            </button>
        @endforeach
    </div>
@endif
