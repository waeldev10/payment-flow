<div
    x-data="{
        confirm: { open: false, action: null },
        openConfirm(action) {
            this.confirm = { open: true, action: action };
        },
        closeConfirm() {
            this.confirm.open = false;
            this.confirm.action = null;
        },
    }"
    @keydown.escape.window="closeConfirm()"
    class="flex flex-wrap items-center gap-2"
>
    @if ($canCancel)
        <x-ui.button :flat="true" type="button" variant="secondary" size="md" @click="openConfirm('cancel')">
            <x-icon name="x-circle" class="h-4 w-4" /> إلغاء الطلب
        </x-ui.button>
    @endif

    @if ($canDelete)
        <x-ui.button :flat="true" type="button" variant="danger" size="md" @click="openConfirm('delete')">
            <x-icon name="trash" class="h-4 w-4" /> حذف الطلب
        </x-ui.button>
    @endif

    @if ($canCancel || $canDelete)
        <x-dashboard.confirmation-dialog title-id="order-confirm-title">
            <h3
                id="order-confirm-title"
                class="text-base font-bold text-foreground"
                x-text="confirm.action === 'cancel' ? 'تأكيد إلغاء الطلب' : 'تأكيد حذف الطلب'"
            ></h3>
            <p
                class="mt-2 text-xs leading-5 text-muted-foreground"
                x-text="confirm.action === 'cancel'
                    ? 'سيتم إلغاء الطلب ولن تتمكن من متابعة الدفع له، ولا يمكن التراجع عن هذا الإجراء.'
                    : 'سيحذف الطلب من قائمة الطلبات مع الاحتفاظ بسجلات الدفع التاريخية وسجل المنتجات.'"
            ></p>
            <p class="mt-2 break-all text-sm font-semibold text-foreground" dir="ltr">{{ $orderNumber }}</p>
            @error('order')
                <p class="mt-2 text-xs font-medium text-destructive">{{ $message }}</p>
            @enderror

            <x-slot:actions>
                <x-ui.button
                    :flat="true"
                    type="button"
                    variant="secondary"
                    size="md"
                    @click="closeConfirm()"
                    wire:loading.attr="disabled"
                    wire:target="cancel,delete"
                >
                    إلغاء
                </x-ui.button>

                @if ($canCancel)
                    <x-ui.button
                        :flat="true"
                        type="button"
                        variant="danger"
                        size="md"
                        x-show="confirm.action === 'cancel'"
                        wire:click="cancel"
                        wire:target="cancel"
                        wire:loading.attr="disabled"
                    >
                        <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="cancel" class="inline-flex items-center gap-2">
                            <x-icon name="check" class="h-4 w-4" />
                            <span>تأكيد الإلغاء</span>
                        </span>
                        <span wire:loading.inline-flex wire:target="cancel" class="inline-flex items-center gap-2">
                            <x-ui.spinner class="h-4 w-4" />
                            <span>جار الإلغاء...</span>
                        </span>
                    </x-ui.button>
                @endif

                @if ($canDelete)
                    <x-ui.button
                        :flat="true"
                        type="button"
                        variant="danger"
                        size="md"
                        x-show="confirm.action === 'delete'"
                        wire:click="delete"
                        wire:target="delete"
                        wire:loading.attr="disabled"
                    >
                        <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="delete" class="inline-flex items-center gap-2">
                            <x-icon name="check" class="h-4 w-4" />
                            <span>تأكيد الحذف</span>
                        </span>
                        <span wire:loading.inline-flex wire:target="delete" class="inline-flex items-center gap-2">
                            <x-ui.spinner class="h-4 w-4" />
                            <span>جار الحذف...</span>
                        </span>
                    </x-ui.button>
                @endif
            </x-slot:actions>
        </x-dashboard.confirmation-dialog>
    @endif
</div>
