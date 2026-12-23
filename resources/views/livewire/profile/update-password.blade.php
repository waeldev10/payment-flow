<x-ui.card :flat="true" class="min-w-0 p-6">
    <form wire:submit="save" class="space-y-6">

        <div>
            <h2 class="text-base font-bold text-foreground">تغيير كلمة المرور</h2>
            <p class="mt-0.5 text-xs text-muted-foreground">أدخل كلمة المرور الحالية ثم اختر كلمة مرور جديدة.</p>
        </div>

        <div>
            <x-ui.label for="current_password">كلمة المرور الحالية</x-ui.label>
            <x-ui.password-input
                id="current_password"
                name="current_password"
                wire:model="current_password"
                autocomplete="current-password"
                wrapper-class="mt-2"
                :error="$errors->has('current_password')"
            />
            @error('current_password')
                <p class="mt-1.5 text-[11px] font-medium text-destructive">{{ $message }}</p>
            @enderror
        </div>

        <div class="grid min-w-0 gap-5 sm:grid-cols-2">
            <div>
                <x-ui.label for="password">كلمة المرور الجديدة</x-ui.label>
                <x-ui.password-input
                    id="password"
                    name="password"
                    wire:model="password"
                    autocomplete="new-password"
                    wrapper-class="mt-2"
                    :error="$errors->has('password')"
                />
                @error('password')
                    <p class="mt-1.5 text-[11px] font-medium text-destructive">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <x-ui.label for="password_confirmation">تأكيد كلمة المرور الجديدة</x-ui.label>
                <x-ui.password-input
                    id="password_confirmation"
                    name="password_confirmation"
                    wire:model="password_confirmation"
                    autocomplete="new-password"
                    wrapper-class="mt-2"
                />
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-3 border-t border-border pt-5">
            <x-ui.button :flat="true" type="submit" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="save" class="inline-flex items-center gap-2">
                    <x-icon name="key" class="h-4 w-4" />
                    <span>تحديث كلمة المرور</span>
                </span>
                <span wire:loading.inline-flex wire:target="save" class="inline-flex items-center gap-2">
                    <x-ui.spinner class="h-4 w-4" />
                    <span>جار التحديث...</span>
                </span>
            </x-ui.button>
        </div>
    </form>
</x-ui.card>
