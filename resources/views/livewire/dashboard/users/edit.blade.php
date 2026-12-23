<x-ui.card :flat="true" class="p-6 lg:col-span-2">
    <form wire:submit="save" class="space-y-6">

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

        <div class="flex flex-wrap items-center justify-end gap-3 border-t border-border pt-6">
            <x-ui.button :flat="true" :href="route('dashboard.users.index', $filters)" variant="secondary">إلغاء</x-ui.button>
            <x-ui.button :flat="true" type="submit" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="save" class="inline-flex items-center gap-2">
                    <x-icon name="check" class="h-4 w-4" />
                    <span>حفظ التعديلات</span>
                </span>
                <span wire:loading.inline-flex wire:target="save" class="inline-flex items-center gap-2">
                    <x-ui.spinner class="h-4 w-4" />
                    <span>جار الحفظ...</span>
                </span>
            </x-ui.button>
        </div>
    </form>
</x-ui.card>
