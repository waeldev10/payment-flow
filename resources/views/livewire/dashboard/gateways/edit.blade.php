<div>
    <form wire:submit="save" class="space-y-5">
        <x-ui.card :flat="true" class="p-5 sm:p-6">
            <div class="space-y-5">
                <div>
                    <h2 class="text-base font-bold text-foreground">بيانات البوابة</h2>
                    <p class="mt-0.5 text-xs leading-5 text-muted-foreground">يمكن تعديل اسم البوابة والعملات المدعومة فقط. رمز البوابة وإعداداتها الحساسة غير قابلة للتعديل من لوحة التحكم.</p>
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <x-ui.label for="gateway_name">اسم البوابة</x-ui.label>
                        <x-ui.input
                            id="gateway_name"
                            name="name"
                            type="text"
                            wire:model="name"
                            autocomplete="off"
                            class="mt-2"
                            :error="$errors->has('name')"
                        />
                        @error('name')
                            <p class="mt-1.5 text-[11px] font-medium text-destructive">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <x-ui.label for="gateway_code">رمز البوابة</x-ui.label>
                        <x-ui.input
                            id="gateway_code"
                            name="code"
                            type="text"
                            :value="$this->gateway->code"
                            readonly
                            disabled
                            dir="ltr"
                            class="mt-2 cursor-not-allowed bg-muted text-muted-foreground"
                        />
                        <p class="mt-1.5 text-[11px] leading-5 text-muted-foreground">رمز ثابت يرتبط بموصل الدفع ولا يمكن تغييره.</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 border-t border-border pt-5">
                    <span class="text-xs font-semibold text-muted-foreground">الحالة الحالية</span>
                    <x-ui.status-badge :status="$this->gateway->is_active ? 'active' : 'inactive'" />
                    <span class="text-[11px] text-muted-foreground">تُدار حالة التفعيل من قائمة بوابات الدفع بشكل مستقل عن التعديل.</span>
                </div>
            </div>
        </x-ui.card>

        <x-ui.card :flat="true" class="p-5 sm:p-6">
            <div class="space-y-5">
                <div>
                    <h2 class="text-base font-bold text-foreground">العملات المدعومة</h2>
                    <p class="mt-0.5 text-xs leading-5 text-muted-foreground">اختر عملة واحدة على الأقل من العملات المهيأة في النظام.</p>
                </div>

                @if ($currencyOptions === [])
                    <p class="rounded-xl border border-destructive/20 bg-destructive/10 px-4 py-3 text-xs text-destructive">لا توجد عملات مهيأة في إعدادات النظام.</p>
                @else
                    <div class="grid gap-3 sm:grid-cols-3">
                        @foreach ($currencyOptions as $currency)
                            <label for="gateway_currency_{{ $currency }}" class="flex cursor-pointer items-center gap-3 rounded-xl border border-border bg-surface px-4 py-3 transition-colors hover:bg-muted/50">
                                <input
                                    id="gateway_currency_{{ $currency }}"
                                    type="checkbox"
                                    value="{{ $currency }}"
                                    wire:model="supported_currencies"
                                    class="ui-checkbox h-4 w-4 rounded border border-input bg-surface"
                                />
                                <span class="text-sm font-semibold text-foreground" dir="ltr">{{ $currency }}</span>
                            </label>
                        @endforeach
                    </div>
                @endif

                @error('supported_currencies')
                    <p class="text-[11px] font-medium text-destructive">{{ $message }}</p>
                @enderror
                @error('supported_currencies.*')
                    <p class="text-[11px] font-medium text-destructive">{{ $message }}</p>
                @enderror
            </div>
        </x-ui.card>

        <div class="flex flex-wrap items-center justify-end gap-2">
            <x-ui.button :flat="true" :href="route('dashboard.gateways.index')" variant="secondary" size="md">إلغاء</x-ui.button>
            <x-ui.button :flat="true" type="submit" variant="primary" size="md" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove.inline-flex wire:target="save" class="inline-flex items-center gap-2">
                    <x-icon name="check" class="h-4 w-4" />
                    حفظ التعديلات
                </span>
                <span wire:loading.inline-flex wire:target="save" class="inline-flex items-center gap-2">
                    <x-ui.spinner class="h-4 w-4" />
                    جار الحفظ...
                </span>
            </x-ui.button>
        </div>
    </form>
</div>
