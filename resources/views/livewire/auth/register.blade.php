<div>
    <div class="text-center">
        <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-primary/10 text-primary" aria-hidden="true">
            <x-icon name="user-plus" class="h-6 w-6" />
        </span>
        <h1 class="mt-3 text-2xl font-bold tracking-tight text-foreground">أنشئ حسابك</h1>
        <p class="mt-1.5 text-sm leading-6 text-muted-foreground">حساب عميل واحد لمتابعة الطلبات والشراء.</p>
    </div>

    <form wire:submit="register" class="mt-6 space-y-4">

        <div>
            <x-ui.label for="name">الاسم الكامل</x-ui.label>
            <x-ui.input
                id="name"
                name="name"
                type="text"
                wire:model="name"
                autocomplete="name"
                placeholder="مثال: خالد العتيبي"
                class="mt-1.5"
                :error="$errors->has('name')"
            />
            @error('name')
                <p class="mt-1.5 text-[11px] font-medium text-destructive">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <x-ui.label for="email">البريد الإلكتروني</x-ui.label>
            <x-ui.input
                id="email"
                name="email"
                type="email"
                wire:model="email"
                autocomplete="email"
                placeholder="name@example.com"
                dir="ltr"
                class="mt-1.5"
                :error="$errors->has('email')"
            />
            @error('email')
                <p class="mt-1.5 text-[11px] font-medium text-destructive">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <x-ui.label for="password">كلمة المرور</x-ui.label>
            <x-ui.password-input
                id="password"
                name="password"
                wire:model="password"
                autocomplete="new-password"
                placeholder="••••••••"
                wrapper-class="mt-1.5"
                :error="$errors->has('password')"
            />
            @error('password')
                <p class="mt-1.5 text-[11px] font-medium text-destructive">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <x-ui.label for="password_confirmation">تأكيد كلمة المرور</x-ui.label>
            <x-ui.password-input
                id="password_confirmation"
                name="password_confirmation"
                wire:model="password_confirmation"
                autocomplete="new-password"
                placeholder="••••••••"
                wrapper-class="mt-1.5"
                :error="$errors->has('password_confirmation')"
            />
            @error('password_confirmation')
                <p class="mt-1.5 text-[11px] font-medium text-destructive">{{ $message }}</p>
            @enderror
        </div>

        <x-ui.button :flat="true" type="submit" class="w-full" wire:loading.attr="disabled" wire:target="register">
            <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="register" class="inline-flex items-center gap-2">
                <x-icon name="user-plus" class="h-4 w-4" />
                <span>إنشاء الحساب</span>
            </span>
            <span wire:loading.inline-flex wire:target="register" class="inline-flex items-center gap-2">
                <x-ui.spinner class="h-4 w-4" />
                <span>جار الإنشاء...</span>
            </span>
        </x-ui.button>

    </form>

    <div class="mt-5 border-t border-border pt-4 text-center">
        <p class="text-sm text-muted-foreground">
            لديك حساب بالفعل؟
            <a href="{{ route('login') }}" wire:navigate class="font-semibold text-link hover:underline">تسجيل الدخول</a>
        </p>
    </div>
</div>
