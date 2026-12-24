@props(['titleId'])

<div
    x-show="confirm.open"
    x-cloak
    @keydown.escape.window="closeConfirm()"
    class="fixed inset-0 z-50 flex items-center justify-center p-4"
    role="dialog"
    aria-modal="true"
    aria-labelledby="{{ $titleId }}"
    x-transition:enter="transition ease-out duration-150"
    x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100"
    x-transition:leave="transition ease-in duration-100"
    x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0"
>
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm dark:bg-black/80" @click="closeConfirm()" aria-hidden="true"></div>

    <div class="relative z-10 w-full max-w-sm rounded-2xl border border-white/40 bg-surface/95 p-5 shadow-xl backdrop-blur-2xl dark:border-white/15 dark:bg-surface/95 text-start">
        {{ $slot }}

        <div class="mt-5 flex flex-wrap items-center justify-start gap-2">
            {{ $actions }}
        </div>
    </div>
</div>
