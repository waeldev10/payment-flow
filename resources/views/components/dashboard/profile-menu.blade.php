@php
    $admin = auth('admin')->user();
    $adminName = $admin?->name ?? 'المشرف';
    $adminEmail = $admin?->email ?? '';
    $adminInitial = mb_substr($adminName, 0, 1);
    $adminAvatar = $admin?->avatar ?? null;
    $adminAvatarUrl = null;

    if (filled($adminAvatar)) {
        $adminAvatarUrl = str_starts_with($adminAvatar, 'http://')
            || str_starts_with($adminAvatar, 'https://')
            || str_starts_with($adminAvatar, 'data:')
            || str_starts_with($adminAvatar, '/')
                ? $adminAvatar
                : asset($adminAvatar);
    }
@endphp

<div
    x-data="{ open: false }"
    @keydown.escape="open = false"
    class="relative"
>
    <button
        type="button"
        @click="open = !open"
        class="group grid h-10 w-10 shrink-0 place-items-center overflow-hidden rounded-xl bg-sidebar text-sidebar-accent transition-all duration-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sidebar-accent"
        aria-label="قائمة الحساب"
        aria-haspopup="menu"
        :aria-expanded="open ? 'true' : 'false'"
        aria-controls="profile-menu"
    >
        @if ($adminAvatarUrl)
            <img src="{{ $adminAvatarUrl }}" alt="" class="h-full w-full object-cover">
        @else
            <span class="text-sm font-bold" aria-hidden="true">{{ $adminInitial }}</span>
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
        id="profile-menu"
        role="menu"
        aria-label="قائمة الحساب"
        class="dropdown-surface absolute end-0 top-full z-50 mt-2 w-64 overflow-hidden rounded-2xl bg-surface"
    >
        <div class="flex items-center gap-3 border-b border-border bg-background/50 px-4 py-3.5">
            <span class="grid h-10 w-10 shrink-0 place-items-center overflow-hidden rounded-xl bg-sidebar text-sm font-bold text-sidebar-accent" aria-hidden="true">
                @if ($adminAvatarUrl)
                    <img src="{{ $adminAvatarUrl }}" alt="" class="h-full w-full object-cover">
                @else
                    {{ $adminInitial }}
                @endif
            </span>
            <span class="min-w-0">
                <span class="block truncate text-sm font-bold text-foreground">{{ $adminName }}</span>
                @if ($adminEmail !== '')
                    <span class="block truncate text-[11px] text-muted-foreground" dir="ltr">{{ $adminEmail }}</span>
                @endif
            </span>
        </div>

        <div class="p-1.5">
            <a
                href="{{ route('dashboard.profile.show') }}"
                wire:navigate
                @click="open = false"
                role="menuitem"
                class="flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-medium text-foreground transition-colors hover:bg-muted"
            >
                <x-icon name="user-cog" class="h-4 w-4 text-muted-foreground" />
                <span>ملفي الشخصي</span>
            </a>

            <a
                href="{{ route('dashboard.settings') }}"
                wire:navigate
                @click="open = false"
                role="menuitem"
                class="flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-medium text-foreground transition-colors hover:bg-muted"
            >
                <x-icon name="settings" class="h-4 w-4 text-muted-foreground" />
                <span>الإعدادات</span>
            </a>

            <form method="POST" action="{{ route('admin.logout') }}" role="none">
                @csrf
                <button
                    type="submit"
                    role="menuitem"
                    @click="open = false"
                    class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-start text-xs font-medium text-destructive transition-colors hover:bg-destructive/10"
                >
                    <x-icon name="log-out" class="h-4 w-4" />
                    <span>تسجيل الخروج</span>
                </button>
            </form>
        </div>
    </div>
</div>
