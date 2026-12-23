<x-dashboard.user-form
    :cancel-route="route('dashboard.users.index')"
    submit-label="إنشاء المستخدم"
    submit-icon="user-plus"
    processing-label="جار الإنشاء..."
>

        <div class="space-y-5">
            <div>
                <h2 class="text-base font-bold text-foreground">البيانات الأساسية</h2>
                <p class="mt-0.5 text-xs text-muted-foreground">الاسم والبريد الإلكتروني المستخدم لتسجيل الدخول.</p>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <x-ui.label for="name">الاسم الكامل</x-ui.label>
                    <x-ui.input
                        id="name"
                        name="name"
                        type="text"
                        wire:model="name"
                        placeholder="مثال: سارة الحربي"
                        autocomplete="name"
                        class="mt-2"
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
                        placeholder="name@example.com"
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

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <x-ui.label for="password">كلمة المرور</x-ui.label>
                    <x-ui.password-input
                        id="password"
                        name="password"
                        wire:model="password"
                        placeholder="أدخل كلمة مرور قوية"
                        autocomplete="new-password"
                        wrapper-class="mt-2"
                        :error="$errors->has('password')"
                    />
                    @error('password')
                        <p class="mt-1.5 text-[11px] font-medium text-destructive">{{ $message }}</p>
                    @enderror
                    <p class="mt-1.5 text-[11px] text-muted-foreground">الحد الأدنى 8 أحرف، ويفضل أن تتضمن أرقاما ورموزا.</p>
                </div>

                <div>
                    <x-ui.label for="password_confirmation">تأكيد كلمة المرور</x-ui.label>
                    <x-ui.password-input
                        id="password_confirmation"
                        name="password_confirmation"
                        wire:model="password_confirmation"
                        placeholder="أعد إدخال كلمة المرور"
                        autocomplete="new-password"
                        wrapper-class="mt-2"
                    />
                </div>
            </div>
        </div>

        <div class="border-t border-border pt-6">
            <div class="space-y-5">
                <div>
                    <h2 class="text-base font-bold text-foreground">الدور</h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">حدد صلاحيات الحساب داخل لوحة التحكم.</p>
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <x-ui.label for="role">الدور</x-ui.label>
                        <x-ui.select
                            id="role"
                            model="role"
                            :value="$role"
                            :options="['customer' => 'عميل', 'admin' => 'مدير']"
                            class="mt-2"
                            :error="$errors->has('role')"
                        />
                        @error('role')
                            <p class="mt-1.5 text-[11px] font-medium text-destructive">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>
        </div>

</x-dashboard.user-form>
