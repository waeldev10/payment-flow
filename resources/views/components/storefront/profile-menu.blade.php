@php
    $user = auth('web')->user();
    $initial = mb_substr($user->name, 0, 1);
@endphp

<div x-data="{ open: false }" @keydown.escape="open = false" class="relative">
    <button
        type="button"
        @click="open = !open"
        class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-sidebar text-sm font-bold text-sidebar-accent transition-colors hover:brightness-110 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
        aria-label="قائمة الحساب"
        aria-haspopup="menu"
        :aria-expanded="open ? 'true' : 'false'"
        aria-controls="storefront-profile-menu"
    >
        <span aria-hidden="true">{{ $initial }}</span>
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
        id="storefront-profile-menu"
        role="menu"
        aria-label="قائمة الحساب"
        class="dropdown-surface absolute end-0 top-full z-50 mt-2 w-64 overflow-hidden rounded-2xl bg-surface"
    >
        <div class="flex items-center gap-3 border-b border-border bg-background/50 px-4 py-3.5">
            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-sidebar text-sm font-bold text-sidebar-accent" aria-hidden="true">
                {{ $initial }}
            </span>
            <span class="min-w-0">
                <span class="block truncate text-sm font-bold text-foreground">{{ $user->name }}</span>
                <span class="block truncate text-[11px] text-muted-foreground" dir="ltr">{{ $user->email }}</span>
            </span>
        </div>

        <div class="space-y-0.5 p-1.5">
            <a href="{{ route('orders.index') }}" wire:navigate @click="open = false" role="menuitem" class="flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-medium text-foreground transition-colors hover:bg-muted">
                <x-icon name="shopping-bag" class="h-4 w-4 text-muted-foreground" />
                <span>طلباتي</span>
            </a>

            <a href="{{ route('profile.show') }}" wire:navigate @click="open = false" role="menuitem" class="flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-medium text-foreground transition-colors hover:bg-muted">
                <x-icon name="user" class="h-4 w-4 text-muted-foreground" />
                <span>الملف الشخصي</span>
            </a>

            <a href="{{ route('notifications.index') }}" wire:navigate @click="open = false" role="menuitem" class="flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-medium text-foreground transition-colors hover:bg-muted">
                <x-icon name="bell" class="h-4 w-4 text-muted-foreground" />
                <span>الإشعارات</span>
            </a>

            @if ($user->role->isAdmin())
                <a href="{{ route('admin.login') }}" wire:navigate @click="open = false" role="menuitem" class="flex items-center gap-2.5 rounded-xl px-3 py-2 text-xs font-medium text-primary transition-colors hover:bg-primary/5">
                    <x-icon name="layout-dashboard" class="h-4 w-4" />
                    <span>لوحة التحكم</span>
                </a>
            @endif

            <form method="POST" action="{{ route('logout') }}" role="none">
                @csrf
                <button type="submit" role="menuitem" @click="open = false" class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-start text-xs font-medium text-destructive transition-colors hover:bg-destructive/10">
                    <x-icon name="log-out" class="h-4 w-4" />
                    <span>تسجيل الخروج</span>
                </button>
            </form>
        </div>
    </div>
</div>
