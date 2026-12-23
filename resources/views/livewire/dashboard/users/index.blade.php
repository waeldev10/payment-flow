@php
    $editFilters = array_filter([
        'q' => $search,
        'role' => $appliedRole,
        'tab' => $tab === 'deleted' ? 'deleted' : '',
    ], fn (string $value): bool => $value !== '');
@endphp

<div
    x-data="{
        tab: $wire.entangle('tab').live,
        confirm: { open: false, action: null, id: null, name: '', processing: false },
        openConfirm(detail) {
            this.confirm = {
                open: true,
                action: detail.action,
                id: detail.id,
                name: detail.name || '',
                processing: false,
            };
        },
        closeConfirm() {
            if (this.confirm.processing) {
                return;
            }

            this.confirm.open = false;
            this.confirm.action = null;
            this.confirm.id = null;
            this.confirm.name = '';
        },
        async confirmAction() {
            if (!this.confirm.action || !this.confirm.id || this.confirm.processing) {
                return;
            }

            const action = this.confirm.action;
            const id = this.confirm.id;

            this.confirm.processing = true;

            try {
                if (action === 'delete') {
                    await $wire.deleteUser(id);
                } else if (action === 'restore') {
                    await $wire.restoreUser(id);
                } else if (action === 'force-delete') {
                    await $wire.forceDeleteUser(id);
                }
            } finally {
                this.confirm.processing = false;
                this.closeConfirm();
            }
        },
    }"
    @keydown.escape.window="closeConfirm()"
    @user-action-requested.window="openConfirm($event.detail)"
    class="space-y-4"
>

    <div class="grid w-full grid-cols-2 gap-1 rounded-xl border border-border bg-surface p-1 sm:w-80" role="tablist" aria-label="تصفية المستخدمين">
        <button
            type="button"
            @click="if (tab !== 'active') tab = 'active'"
            role="tab"
            :aria-selected="tab === 'active' ? 'true' : 'false'"
            :class="tab === 'active'
                ? 'bg-primary text-primary-foreground ring-1 ring-inset ring-accent/40'
                : 'text-muted-foreground hover:bg-muted hover:text-foreground'"
            class="w-full rounded-lg px-3 py-2 text-center text-xs font-semibold transition-colors"
        >
            المستخدمون النشطون
        </button>

        <button
            type="button"
            @click="if (tab !== 'deleted') tab = 'deleted'"
            role="tab"
            :aria-selected="tab === 'deleted' ? 'true' : 'false'"
            :class="tab === 'deleted'
                ? 'bg-primary text-primary-foreground ring-1 ring-inset ring-accent/40'
                : 'text-muted-foreground hover:bg-muted hover:text-foreground'"
            class="w-full rounded-lg px-3 py-2 text-center text-xs font-semibold transition-colors"
        >
            المحذوفون
        </button>
    </div>

    <x-ui.card :flat="true" class="p-4">
        <form wire:submit="applyFilters" class="flex flex-col gap-3 lg:flex-row lg:items-center">
            <div class="min-w-0 flex-1">
                <label for="user_search" class="sr-only">بحث في المستخدمين</label>
                <x-ui.search-input
                    id="user_search"
                    name="user_search"
                    wire:model.live.debounce.450ms="search"
                    placeholder="ابحث بالاسم أو البريد الإلكتروني..."
                />
            </div>

            <div class="flex flex-wrap items-center gap-2 sm:flex-nowrap">
                <label for="user_role" class="sr-only">تصفية حسب الدور</label>
                <x-ui.select
                    id="user_role"
                    model="role"
                    :value="$role"
                    :options="['' => 'جميع الأدوار', 'customer' => 'عميل', 'admin' => 'مدير']"
                    class="w-full sm:w-48"
                    aria-label="تصفية حسب الدور"
                />

                <x-ui.button :flat="true" type="submit" variant="accent" size="md" wire:loading.attr="disabled" wire:target="applyFilters">
                    <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="applyFilters" class="inline-flex items-center gap-2">
                        <x-icon name="filter" class="h-4 w-4" />
                        <span>تصفية</span>
                    </span>
                    <span wire:loading.inline-flex wire:target="applyFilters" class="inline-flex items-center gap-2">
                        <x-ui.spinner class="h-4 w-4" />
                        <span>جار التصفية...</span>
                    </span>
                </x-ui.button>

                <x-ui.button
                    :flat="true"
                    type="button"
                    wire:click="clearSearch"
                    wire:loading.attr="disabled"
                    wire:target="clearSearch"
                    variant="ghost"
                    size="md"
                    x-show="$wire.role !== '' || $wire.search !== '' || $wire.appliedRole !== ''"
                    x-cloak
                >
                    <x-icon name="x" class="h-4 w-4" />
                    <span>مسح</span>
                </x-ui.button>
            </div>
        </form>
    </x-ui.card>

    <x-ui.card :flat="true" class="overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
            <div>
                <h2 class="text-sm font-bold text-foreground">{{ $tab === 'deleted' ? 'المستخدمون المحذوفون' : 'قائمة المستخدمين' }}</h2>
                <p class="mt-0.5 text-xs text-muted-foreground">
                    عرض {{ $this->users->count() }} من أصل {{ $this->users->total() }} مستخدم.
                </p>
            </div>
            <span wire:loading.inline-flex class="inline-flex items-center gap-2 text-xs text-muted-foreground">
                <x-ui.spinner class="h-3.5 w-3.5" />
                جار التحديث...
            </span>
        </div>

        <x-dashboard.users-table :users="$this->users" :deleted="$tab === 'deleted'" :filters="$editFilters"
            :filtered="trim($search) !== '' || $appliedRole !== ''" />

        <div>
        @if ($this->users->hasPages()) {{ $this->users->links('vendor.pagination.dashboard') }} @endif
        </div>
    </x-ui.card>

    <x-dashboard.confirmation-dialog title-id="user-confirm-title">
        <h3 id="user-confirm-title" class="text-base font-bold text-foreground" x-text="confirm.action === 'delete' ? 'تأكيد حذف المستخدم' : (confirm.action === 'force-delete' ? 'تأكيد الحذف النهائي' : 'تأكيد استعادة المستخدم')"></h3>
        <p class="mt-2 text-xs leading-5 text-muted-foreground">
            <span x-text="confirm.action === 'delete'
                ? 'سيتم نقل المستخدم إلى قائمة المحذوفين ويمكن استعادته لاحقا: '
                : (confirm.action === 'force-delete'
                    ? 'سيتم حذف المستخدم نهائيا من النظام ولا يمكن استعادته لاحقا: '
                    : 'سيتم استعادة المستخدم وإعادته إلى قائمة المستخدمين النشطين: ')"></span>
            <span class="font-semibold text-foreground" x-text="confirm.name"></span>
        </p>

        <x-slot:actions>
            <x-ui.button :flat="true" type="button" variant="secondary" size="md" @click="closeConfirm()" x-bind:disabled="confirm.processing">إلغاء</x-ui.button>
            <x-ui.button :flat="true" type="button" variant="danger" size="md" x-show="confirm.action === 'delete' || confirm.action === 'force-delete'" x-cloak @click="confirmAction()" x-bind:disabled="confirm.processing">
                <span x-show="!confirm.processing" class="inline-flex items-center gap-2"><x-icon name="trash" class="h-4 w-4" /><span x-text="confirm.action === 'force-delete' ? 'تأكيد الحذف النهائي' : 'تأكيد الحذف'"></span></span>
                <span x-show="confirm.processing" x-cloak class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /><span x-text="confirm.action === 'force-delete' ? 'جار الحذف نهائيا...' : 'جار الحذف...'"></span></span>
            </x-ui.button>
            <x-ui.button :flat="true" type="button" size="md" x-show="confirm.action === 'restore'" x-cloak @click="confirmAction()" x-bind:disabled="confirm.processing">
                <span x-show="!confirm.processing" class="inline-flex items-center gap-2"><x-icon name="rotate-ccw" class="h-4 w-4" /> تأكيد الاستعادة</span>
                <span x-show="confirm.processing" x-cloak class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /> جار الاستعادة...</span>
            </x-ui.button>
        </x-slot:actions>
    </x-dashboard.confirmation-dialog>

</div>
