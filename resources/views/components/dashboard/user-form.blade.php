@props(['cancelRoute', 'submitLabel', 'submitIcon', 'processingLabel'])

<x-ui.card :flat="true" class="p-6 lg:col-span-2">
    <form wire:submit="save" class="space-y-6">
        {{ $slot }}

        <div class="flex flex-wrap items-center justify-end gap-3 border-t border-border pt-6">
            <x-ui.button :flat="true" :href="$cancelRoute" variant="secondary">إلغاء</x-ui.button>
            <x-ui.button :flat="true" type="submit" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="save" class="inline-flex items-center gap-2">
                    <x-icon :name="$submitIcon" class="h-4 w-4" />
                    <span>{{ $submitLabel }}</span>
                </span>
                <span wire:loading.inline-flex wire:target="save" class="inline-flex items-center gap-2">
                    <x-ui.spinner class="h-4 w-4" />
                    <span>{{ $processingLabel }}</span>
                </span>
            </x-ui.button>
        </div>
    </form>
</x-ui.card>
