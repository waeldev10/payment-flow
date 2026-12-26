<div
    x-data="{
        confirm: { open: false, active: false, processing: false },
        deleteConfirm: { open: false, processing: false },
        openConfirm(active) {
            this.confirm = { open: true, active: active, processing: false };
        },
        closeConfirm() {
            if (!this.confirm.processing) {
                this.confirm.open = false;
                this.confirm.active = false;
                this.confirm.processing = false;
            }
        },
        async confirmAction() {
            if (this.confirm.processing) {
                return;
            }

            this.confirm.processing = true;

            try {
                await $wire.toggle();
            } finally {
                this.confirm.processing = false;
                this.closeConfirm();
            }
        },
        openDeleteConfirm() {
            this.deleteConfirm = { open: true, processing: false };
        },
        closeDeleteConfirm() {
            if (!this.deleteConfirm.processing) {
                this.deleteConfirm.open = false;
                this.deleteConfirm.processing = false;
            }
        },
        async confirmDelete() {
            if (this.deleteConfirm.processing) {
                return;
            }

            this.deleteConfirm.processing = true;

            try {
                await $wire.deleteGateway();
            } finally {
                this.deleteConfirm.processing = false;
                this.closeDeleteConfirm();
            }
        },
    }"
    @keydown.escape.window="closeConfirm(); closeDeleteConfirm()"
    class="flex flex-wrap items-center gap-2"
>
    <x-ui.button
        :flat="true"
        type="button"
        :variant="$isActive ? 'secondary' : 'primary'"
        size="sm"
        @click="openConfirm({{ $isActive ? 'false' : 'true' }})"
        wire:loading.attr="disabled"
        wire:target="toggle, deleteGateway"
    >
        <span wire:loading.remove.inline-flex wire:target="toggle">{{ $isActive ? 'تعطيل' : 'تفعيل' }}</span>
        <span wire:loading.inline-flex wire:target="toggle" class="inline-flex items-center gap-1"><x-ui.spinner class="h-3.5 w-3.5" /> جار التحديث…</span>
    </x-ui.button>

    @if ($canDelete)
        <x-ui.button
            :flat="true"
            type="button"
            variant="ghost"
            size="sm"
            class="text-destructive hover:bg-destructive/10 hover:text-destructive"
            @click="openDeleteConfirm()"
            wire:loading.attr="disabled"
            wire:target="toggle, deleteGateway"
        >
            <span wire:loading.remove.inline-flex wire:target="deleteGateway" class="inline-flex items-center gap-1">
                <x-icon name="trash" class="h-3.5 w-3.5" />
                حذف
            </span>
            <span wire:loading.inline-flex wire:target="deleteGateway" class="inline-flex items-center gap-1"><x-ui.spinner class="h-3.5 w-3.5" /> جار الحذف…</span>
        </x-ui.button>
    @endif

    <x-dashboard.confirmation-dialog :title-id="'gateway-confirm-'.$gatewayId">
        <h3 :id="'gateway-confirm-'.$gatewayId" class="text-base font-bold text-foreground" x-text="confirm.active ? 'تأكيد تفعيل بوابة الدفع' : 'تأكيد تعطيل بوابة الدفع'"></h3>
        <p class="mt-2 text-xs leading-5 text-muted-foreground" x-text="confirm.active ? 'سيتم تفعيل بوابة الدفع وتمكين إنشاء محاولات دفع جديدة عبرها.' : 'سيتم تعطيل بوابة الدفع ومنع إنشاء محاولات دفع جديدة عبرها؛ لن يؤثر ذلك على المدفوعات الحالية أو أحداث الويب هوك.'"></p>
        <p class="mt-2 break-words text-sm font-semibold text-foreground" x-text="gatewayName"></p>

        <x-slot:actions>
            <x-ui.button :flat="true" type="button" variant="secondary" size="md" @click="closeConfirm()" x-bind:disabled="confirm.processing">إلغاء</x-ui.button>
            <x-ui.button
                :flat="true"
                type="button"
                variant="primary"
                size="md"
                @click="confirmAction()"
                x-bind:disabled="confirm.processing"
                wire:loading.attr="disabled"
                wire:target="toggle"
            >
                <span wire:loading.remove.inline-flex wire:target="toggle" class="inline-flex items-center gap-2" x-text="confirm.active ? 'تأكيد التفعيل' : 'تأكيد التعطيل'"></span>
                <span wire:loading.inline-flex wire:target="toggle" class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /> جار التحديث…</span>
            </x-ui.button>
        </x-slot:actions>
    </x-dashboard.confirmation-dialog>

    @if ($canDelete)
        <x-dashboard.confirmation-dialog :title-id="'gateway-delete-confirm-'.$gatewayId">
            <h3 :id="'gateway-delete-confirm-'.$gatewayId" class="text-base font-bold text-foreground">تأكيد حذف بوابة الدفع</h3>
            <p class="mt-2 text-xs leading-5 text-muted-foreground">سيتم تعطيل بوابة الدفع ونقلها إلى سلة المحذوفات. يمكن استعادتها لاحقاً من سلة المحذوفات مع إبقائها غير مفعلة.</p>
            <p class="mt-2 break-words text-sm font-semibold text-foreground" x-text="gatewayName"></p>

            <x-slot:actions>
                <x-ui.button :flat="true" type="button" variant="secondary" size="md" @click="closeDeleteConfirm()" x-bind:disabled="deleteConfirm.processing">إلغاء</x-ui.button>
                <x-ui.button
                    :flat="true"
                    type="button"
                    variant="danger"
                    size="md"
                    @click="confirmDelete()"
                    x-bind:disabled="deleteConfirm.processing"
                    wire:loading.attr="disabled"
                    wire:target="deleteGateway"
                >
                    <span wire:loading.remove.inline-flex wire:target="deleteGateway">تأكيد الحذف</span>
                    <span wire:loading.inline-flex wire:target="deleteGateway" class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /> جار الحذف…</span>
                </x-ui.button>
            </x-slot:actions>
        </x-dashboard.confirmation-dialog>
    @endif
</div>
