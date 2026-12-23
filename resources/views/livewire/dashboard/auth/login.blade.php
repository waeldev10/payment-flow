<div>
    <form wire:submit="login" class="mt-6 space-y-4">

        <div>
            <x-ui.label for="admin_email">البريد الإلكتروني</x-ui.label>
            <x-ui.input
                id="admin_email"
                name="email"
                type="email"
                wire:model="email"
                autocomplete="email"
                placeholder="admin@paymentflow.test"
                dir="ltr"
                class="mt-1.5"
                :error="$errors->has('email')"
            />
            @error('email')
                <p class="mt-1.5 text-[11px] font-medium text-destructive">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <x-ui.label for="admin_password">كلمة المرور</x-ui.label>
            <x-ui.password-input
                id="admin_password"
                name="password"
                wire:model="password"
                autocomplete="current-password"
                placeholder="••••••••"
                wrapper-class="mt-1.5"
                :error="$errors->has('password')"
            />
            @error('password')
                <p class="mt-1.5 text-[11px] font-medium text-destructive">{{ $message }}</p>
            @enderror
        </div>

        <label class="flex items-center gap-2.5 text-sm text-foreground">
            <input type="checkbox" wire:model="remember" class="ui-checkbox h-4 w-4 rounded border border-input bg-surface" />
            <span>تذكرني على هذا الجهاز</span>
        </label>

        <x-ui.button :flat="true" type="submit" class="w-full" wire:loading.attr="disabled" wire:target="login">
            <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="login" class="inline-flex items-center gap-2">
                <x-icon name="log-out" class="h-4 w-4 rotate-180" />
                <span>دخول</span>
            </span>
            <span wire:loading.inline-flex wire:target="login" class="inline-flex items-center gap-2">
                <x-ui.spinner class="h-4 w-4" />
                <span>جار الدخول...</span>
            </span>
        </x-ui.button>

    </form>
</div>
