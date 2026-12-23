<x-dashboard.user-form
    :cancel-route="route('dashboard.users.index', $filters)"
    submit-label="حفظ التعديلات"
    submit-icon="check"
    processing-label="جار الحفظ..."
>

        <div class="space-y-5">
            <div>
                <h2 class="text-base font-bold text-foreground">بيانات المستخدم</h2>
                <p class="mt-0.5 text-xs text-muted-foreground">تحديث الاسم والبريد الإلكتروني.</p>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <x-ui.label for="edit_name">الاسم الكامل</x-ui.label>
                    <x-ui.input
                        id="edit_name"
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
                    <x-ui.label for="edit_email">البريد الإلكتروني</x-ui.label>
                    <x-ui.input
                        id="edit_email"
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
        </div>

        @if (! $this->selfTarget)
            <div class="border-t border-border pt-6">
                <div class="space-y-5">
                    <div>
                        <h2 class="text-base font-bold text-foreground">الدور</h2>
                        <p class="mt-0.5 text-xs text-muted-foreground">حدد صلاحيات الحساب داخل لوحة التحكم.</p>
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <x-ui.label for="edit_role">الدور</x-ui.label>
                            <x-ui.select
                                id="edit_role"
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
        @endif

</x-dashboard.user-form>
