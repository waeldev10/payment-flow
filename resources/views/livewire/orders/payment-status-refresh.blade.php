<div @class(['shrink-0', 'w-full' => $layout === 'full']) @if ($polling) wire:poll.3s="pollStatus" @endif>
    <x-ui.button
        :flat="true"
        type="button"
        variant="secondary"
        :size="$layout === 'inline' ? 'sm' : 'md'"
        :class="$layout === 'full' ? 'w-full' : ''"
        wire:click="refresh"
        wire:target="refresh"
        wire:loading.attr="disabled"
    >
        <span wire:loading.remove.inline-flex wire:target="refresh" class="inline-flex items-center gap-1.5">
            <x-icon name="refresh" class="h-3.5 w-3.5" />
            <span>{{ __('payments.return_refresh') }}</span>
        </span>
        <span wire:loading.inline-flex wire:target="refresh" class="inline-flex items-center gap-1.5">
            <x-ui.spinner class="h-3.5 w-3.5" />
            <span>{{ __('payments.return_refreshing') }}</span>
        </span>
    </x-ui.button>

    @if ($layout === 'full' && $polling)
        <p role="status" class="mt-2 text-center text-[11px] leading-5 text-muted-foreground">{{ __('payments.return_verifying') }}</p>
    @elseif ($layout === 'full' && $pollTimedOut)
        <p role="status" class="mt-2 text-center text-[11px] leading-5 text-muted-foreground">{{ __('payments.return_poll_timeout') }}</p>
    @endif
</div>
