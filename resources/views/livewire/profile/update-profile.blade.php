<x-ui.card :flat="true" class="min-w-0 p-6">
    <form wire:submit="save" class="space-y-6">

        <div>
            <h2 class="text-base font-bold text-foreground">تعديل البيانات</h2>
            <p class="mt-0.5 text-xs text-muted-foreground">يمكنك تحديث الاسم الكامل والبريد الإلكتروني.</p>
        </div>

        <div class="grid min-w-0 gap-5">
            <div>
                <x-ui.label for="profile_name">الاسم الكامل</x-ui.label>
                <x-ui.input
                    id="profile_name"
                    name="name"
                    type="text"
                    wire:model="name"
                    autocomplete="name"
                    class="mt-2"
                    :error="$errors->has('name')"
                />
                @error('name')
                    <p class="mt-1.5 text-[11px] font-medium text-destructive">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <x-ui.label for="profile_email">البريد الإلكتروني</x-ui.label>
                <x-ui.input
                    id="profile_email"
                    name="email"
                    type="email"
                    wire:model="email"
                    autocomplete="email"
                    dir="ltr"
                    class="mt-2 text-start"
                    :error="$errors->has('email')"
                />
                @error('email')
                    <p class="mt-1.5 text-[11px] font-medium text-destructive">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-3 border-t border-border pt-5">
            <x-ui.button :flat="true" type="submit" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="save" class="inline-flex items-center gap-2">
                    <x-icon name="check" class="h-4 w-4" />
                    <span>حفظ التغييرات</span>
                </span>
                <span wire:loading.inline-flex wire:target="save" class="inline-flex items-center gap-2">
                    <x-ui.spinner class="h-4 w-4" />
                    <span>جار الحفظ...</span>
                </span>
            </x-ui.button>
        </div>
    </form>
</x-ui.card>
