<div
    x-data="{
        tab: $wire.entangle('type').live,
        pending: { dateFrom: @js($dateFrom), dateTo: @js($dateTo) },
        confirm: { open: false, action: '', type: '', id: '', label: '', typeLabel: '', processing: false },
        openConfirm(action, type, id, label, typeLabel) {
            this.confirm = { open: true, action: action, type: type, id: id, label: label, typeLabel: typeLabel, processing: false };
        },
        closeConfirm() {
            if (!this.confirm.processing) {
                this.confirm = { open: false, action: '', type: '', id: '', label: '', typeLabel: '', processing: false };
            }
        },
        async confirmAction() {
            if (this.confirm.processing) {
                return;
            }

            this.confirm.processing = true;

            try {
                await $wire.runAction(this.confirm.action, this.confirm.type, this.confirm.id);
            } finally {
                this.confirm.processing = false;
                this.closeConfirm();
            }
        },
        async applyFilters() {
            await $wire.applyFilters(this.pending.dateFrom, this.pending.dateTo);
        },
        async clearFilters() {
            this.pending = { dateFrom: '', dateTo: '' };
            await $wire.clearFilters();
        },
    }"
    class="space-y-5"
>
    @php($counts = $this->data['counts'])

    <div class="flex items-start gap-3 rounded-xl border border-info/20 bg-info/10 px-4 py-3 text-xs leading-5 text-foreground">
        <x-icon name="shield-check" class="mt-0.5 h-4 w-4 shrink-0 text-info" />
        <p>
            المدفوعات ومحاولات الدفع والاستردادات وأحداث الويب هوك سجلات مالية وتشغيلية محفوظة، ولذلك لا تظهر في سلة المحذوفات ولا يمكن حذفها. يقتصر الحذف النهائي هنا على السجلات التي تسمح بها قواعد الارتباط والأمان.
        </p>
    </div>

    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <x-dashboard.stat-card title="المستخدمون المحذوفون" :value="$counts['users']" icon="users" />
        <x-dashboard.stat-card title="المنتجات المحذوفة" :value="$counts['products']" icon="package" />
        <x-dashboard.stat-card title="الطلبات المحذوفة" :value="$counts['orders']" icon="shopping-bag" />
        <x-dashboard.stat-card title="بوابات الدفع المحذوفة" :value="$counts['gateways']" icon="wallet" />
    </div>

    <div class="grid w-full grid-cols-2 gap-1 rounded-xl border border-border bg-surface p-1 sm:grid-cols-4" role="tablist" aria-label="أنواع السجلات المحذوفة">
        @foreach (['products' => 'المنتجات', 'orders' => 'الطلبات', 'users' => 'المستخدمون', 'gateways' => 'بوابات الدفع'] as $typeKey => $typeLabel)
            <button
                type="button"
                @click="if (tab !== '{{ $typeKey }}') tab = '{{ $typeKey }}'"
                role="tab"
                :aria-selected="tab === '{{ $typeKey }}' ? 'true' : 'false'"
                :class="tab === '{{ $typeKey }}' ? 'bg-primary text-primary-foreground ring-1 ring-inset ring-accent/40' : 'text-muted-foreground hover:bg-muted hover:text-foreground'"
                class="inline-flex w-full items-center justify-center gap-2 rounded-lg px-3 py-2 text-center text-xs font-semibold transition-colors"
            >
                <span>{{ $typeLabel }}</span>
                <span class="rounded-full bg-black/10 px-1.5 py-0.5 text-[10px] tabular-nums dark:bg-white/10">{{ $counts[$typeKey] }}</span>
            </button>
        @endforeach
    </div>

    <x-ui.card :flat="true" class="space-y-3 p-4 sm:p-5">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-end">
            <div class="min-w-0 flex-1">
                <label for="trash_search" class="sr-only">البحث في سلة المحذوفات</label>
                <x-ui.search-input id="trash_search" name="trash_search" wire:model.live.debounce.450ms="search" placeholder="ابحث بالاسم أو البريد أو رقم الطلب..." />
                @error('search') <p class="mt-1 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
            </div>

            <div class="flex min-w-0 flex-wrap items-end gap-2">
                <div class="min-w-0 w-full sm:w-40">
                    <x-ui.date-input
                        id="trash_from"
                        x-model="pending.dateFrom"
                        :value="$dateFrom"
                        label="حُذف من تاريخ"
                        placeholder="تاريخ البداية"
                        x-bind:data-max-date="pending.dateTo"
                        :error="$errors->has('dateFrom')"
                    />
                </div>

                <div class="min-w-0 w-full sm:w-40">
                    <x-ui.date-input
                        id="trash_to"
                        x-model="pending.dateTo"
                        :value="$dateTo"
                        label="حُذف إلى تاريخ"
                        placeholder="تاريخ الانتهاء"
                        x-bind:data-min-date="pending.dateFrom"
                        :error="$errors->has('dateTo')"
                    />
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <x-ui.button :flat="true" type="button" variant="accent" size="md" @click="applyFilters()" wire:loading.attr="disabled" wire:target="applyFilters">
                        <span wire:loading.remove.inline-flex wire:target="applyFilters" class="inline-flex items-center gap-2"><x-icon name="filter" class="h-4 w-4" /> تصفية</span>
                        <span wire:loading.inline-flex wire:target="applyFilters" class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /> جار التصفية...</span>
                    </x-ui.button>
                    <x-ui.button :flat="true" type="button" @click="clearFilters()" wire:loading.attr="disabled" wire:target="clearFilters, runAction" variant="ghost" size="md" x-show="$wire.search !== '' || pending.dateFrom !== '' || pending.dateTo !== ''" x-cloak>
                        <x-icon name="x" class="h-4 w-4" /> مسح
                    </x-ui.button>
                </div>
            </div>
        </div>

        @error('dateFrom') <p class="text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
        @error('dateTo') <p class="text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
    </x-ui.card>

    @php($items = $this->data['items'])

    <x-ui.card :flat="true" class="overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
            <div class="min-w-0">
                <h2 class="text-sm font-bold text-foreground">
                    {{ ['products' => 'المنتجات المحذوفة', 'orders' => 'الطلبات المحذوفة', 'users' => 'المستخدمون المحذوفون', 'gateways' => 'بوابات الدفع المحذوفة'][$type] }}
                </h2>
                <p class="mt-0.5 text-xs text-muted-foreground">عرض {{ $items->count() }} من أصل {{ $items->total() }} سجل.</p>
                <p class="mt-1 text-[11px] leading-5 text-muted-foreground">
                    الاستعادة تعيد السجل إلى قائمته النشطة. الحذف النهائي لا يمكن التراجع عنه، وقد يُمنع تلقائياً عند وجود سجلات مرتبطة.
                </p>
            </div>
            <span wire:loading.inline-flex wire:target="search,applyFilters,clearFilters,runAction,gotoPage,previousPage,nextPage" class="items-center gap-2 text-xs text-muted-foreground"><x-ui.spinner class="h-3.5 w-3.5" /> جار التحديث...</span>
        </div>

        @if ($items->isEmpty())
            <x-ui.empty-state
                class="m-4"
                :icon="['products' => 'package', 'orders' => 'shopping-bag', 'users' => 'users', 'gateways' => 'wallet'][$type]"
                :title="trim($search) !== '' || $dateFrom !== '' || $dateTo !== '' ? 'لا توجد سجلات محذوفة مطابقة' : 'لا توجد سجلات محذوفة في هذا القسم'"
                :description="trim($search) !== '' || $dateFrom !== '' || $dateTo !== '' ? 'جرّب تغيير البحث أو نطاق التاريخ.' : 'ستظهر السجلات هنا بعد نقلها إلى سلة المحذوفات.'"
            />
        @else
            <div class="overflow-x-auto border-t border-border">
                @if ($type === 'users')
                    <table class="w-full min-w-[58rem] border-separate border-spacing-0 text-center text-sm">
                        <thead>
                            <tr>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">المستخدم</th>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">البريد الإلكتروني</th>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">الدور</th>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">تاريخ الحذف</th>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $user)
                                <tr wire:key="trash-user-{{ $user->id }}" class="border-b border-border/70 transition-colors last:border-0 hover:bg-muted/40">
                                    <td class="whitespace-nowrap px-4 py-3 text-sm font-semibold text-foreground">{{ $user->name }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-xs text-muted-foreground"><span dir="ltr">{{ $user->email }}</span></td>
                                    <td class="whitespace-nowrap px-4 py-3"><x-ui.status-badge :status="$user->role->value" /></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-xs text-muted-foreground">{{ $user->deleted_at?->locale('ar')->translatedFormat('j F Y') }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <div class="flex items-center justify-center gap-1.5">
                                            <button type="button" data-label="{{ $user->name }}" @click="openConfirm('restore', 'users', '{{ $user->id }}', $el.dataset.label, 'مستخدم')" class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-primary transition-colors hover:border-primary/20 hover:bg-primary/10" aria-label="استعادة المستخدم {{ $user->name }}" title="استعادة">
                                                <x-icon name="rotate-ccw" class="h-4 w-4" />
                                            </button>
                                            @if (auth('admin')->id() !== $user->id)
                                                <button type="button" data-label="{{ $user->name }}" @click="openConfirm('force-delete', 'users', '{{ $user->id }}', $el.dataset.label, 'مستخدم')" class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-destructive/75 transition-colors hover:border-destructive/20 hover:bg-destructive/10 hover:text-destructive" aria-label="حذف المستخدم {{ $user->name }} نهائياً" title="حذف نهائي">
                                                    <x-icon name="trash" class="h-4 w-4" />
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @elseif ($type === 'products')
                    <table class="w-full min-w-[56rem] border-separate border-spacing-0 text-center text-sm">
                        <thead>
                            <tr>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">المنتج</th>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">السعر</th>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">الحالة</th>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">تاريخ الحذف</th>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $product)
                                <tr wire:key="trash-product-{{ $product->id }}" class="border-b border-border/70 transition-colors last:border-0 hover:bg-muted/40">
                                    <td class="px-4 py-3 text-start">
                                        <span class="block text-sm font-semibold text-foreground">{{ $product->name }}</span>
                                        <span class="block text-xs text-muted-foreground" dir="ltr">{{ $product->slug }}</span>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-xs font-semibold text-foreground">{{ $product->formattedPrice() }}</td>
                                    <td class="whitespace-nowrap px-4 py-3"><x-ui.status-badge :status="$product->is_active ? 'active' : 'inactive'" /></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-xs text-muted-foreground">{{ $product->deleted_at?->locale('ar')->translatedFormat('j F Y') }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <div class="flex items-center justify-center gap-1.5">
                                            <button type="button" data-label="{{ $product->name }}" @click="openConfirm('restore', 'products', '{{ $product->id }}', $el.dataset.label, 'منتج')" class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-primary transition-colors hover:border-primary/20 hover:bg-primary/10" aria-label="استعادة المنتج {{ $product->name }}" title="استعادة">
                                                <x-icon name="rotate-ccw" class="h-4 w-4" />
                                            </button>
                                            <button type="button" data-label="{{ $product->name }}" @click="openConfirm('force-delete', 'products', '{{ $product->id }}', $el.dataset.label, 'منتج')" class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-destructive/75 transition-colors hover:border-destructive/20 hover:bg-destructive/10 hover:text-destructive" aria-label="حذف المنتج {{ $product->name }} نهائياً" title="حذف نهائي">
                                                <x-icon name="trash" class="h-4 w-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @elseif ($type === 'orders')
                    <table class="w-full min-w-[62rem] border-separate border-spacing-0 text-center text-sm">
                        <thead>
                            <tr>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">رقم الطلب</th>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">العميل</th>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">الإجمالي</th>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">الحالة</th>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">تاريخ الحذف</th>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $order)
                                @php($canForceDelete = $order->status->value === 'cancelled' && (int) $order->payments_count === 0)
                                <tr wire:key="trash-order-{{ $order->id }}" class="border-b border-border/70 transition-colors last:border-0 hover:bg-muted/40">
                                    <td class="whitespace-nowrap px-4 py-3 font-bold text-foreground" dir="ltr">{{ $order->order_number }}</td>
                                    <td class="px-4 py-3">
                                        <span class="block font-semibold text-foreground">{{ $order->user?->name ?? 'مستخدم محذوف' }}</span>
                                        <span class="block text-xs text-muted-foreground" dir="ltr">{{ $order->customer_email }}</span>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-xs font-bold tabular-nums text-foreground">{{ number_format($order->total_amount / 100, 2) }} {{ $order->currency }}</td>
                                    <td class="whitespace-nowrap px-4 py-3"><x-ui.status-badge :status="$order->status->value" /></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-xs text-muted-foreground">{{ $order->deleted_at?->locale('ar')->translatedFormat('j F Y') }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <div class="flex items-center justify-center gap-1.5">
                                            <button type="button" data-label="{{ $order->order_number }}" @click="openConfirm('restore', 'orders', '{{ $order->id }}', $el.dataset.label, 'طلب')" class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-primary transition-colors hover:border-primary/20 hover:bg-primary/10" aria-label="استعادة الطلب {{ $order->order_number }}" title="استعادة">
                                                <x-icon name="rotate-ccw" class="h-4 w-4" />
                                            </button>
                                            @if ($canForceDelete)
                                                <button type="button" data-label="{{ $order->order_number }}" @click="openConfirm('force-delete', 'orders', '{{ $order->id }}', $el.dataset.label, 'طلب')" class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-destructive/75 transition-colors hover:border-destructive/20 hover:bg-destructive/10 hover:text-destructive" aria-label="حذف الطلب {{ $order->order_number }} نهائياً" title="حذف نهائي">
                                                    <x-icon name="trash" class="h-4 w-4" />
                                                </button>
                                            @else
                                                <button type="button" disabled aria-disabled="true" aria-label="لا يمكن حذف الطلب {{ $order->order_number }} نهائياً لوجود سجلات دفع محفوظة" title="لا يمكن الحذف النهائي لوجود سجلات دفع محفوظة" class="grid h-8 w-8 cursor-not-allowed place-items-center rounded-lg border border-transparent text-muted-foreground/40 opacity-50">
                                                    <x-icon name="trash" class="h-4 w-4" />
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <table class="w-full min-w-[54rem] border-separate border-spacing-0 text-center text-sm">
                        <thead>
                            <tr>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">البوابة</th>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">الرمز</th>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">الحالة</th>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">تاريخ الحذف</th>
                                <th scope="col" class="whitespace-nowrap border-y-2 border-border px-4 py-4 text-center text-[11px] font-bold text-muted-foreground">الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $gateway)
                                @php($canForceDelete = (int) $gateway->attempts_count === 0 && (int) $gateway->webhook_events_count === 0)
                                <tr wire:key="trash-gateway-{{ $gateway->id }}" class="border-b border-border/70 transition-colors last:border-0 hover:bg-muted/40">
                                    <td class="whitespace-nowrap px-4 py-3 text-sm font-semibold text-foreground">{{ $gateway->name }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-xs text-muted-foreground" dir="ltr">{{ $gateway->code }}</td>
                                    <td class="whitespace-nowrap px-4 py-3"><x-ui.status-badge :status="$gateway->is_active ? 'active' : 'inactive'" /></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-xs text-muted-foreground">{{ $gateway->deleted_at?->locale('ar')->translatedFormat('j F Y') }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <div class="flex items-center justify-center gap-1.5">
                                            <button type="button" data-label="{{ $gateway->name }}" @click="openConfirm('restore', 'gateways', '{{ $gateway->id }}', $el.dataset.label, 'بوابة دفع')" class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-primary transition-colors hover:border-primary/20 hover:bg-primary/10" aria-label="استعادة بوابة الدفع {{ $gateway->name }}" title="استعادة (ستعود غير مفعلة)">
                                                <x-icon name="rotate-ccw" class="h-4 w-4" />
                                            </button>
                                            @if ($canForceDelete)
                                                <button type="button" data-label="{{ $gateway->name }}" @click="openConfirm('force-delete', 'gateways', '{{ $gateway->id }}', $el.dataset.label, 'بوابة دفع')" class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-destructive/75 transition-colors hover:border-destructive/20 hover:bg-destructive/10 hover:text-destructive" aria-label="حذف بوابة الدفع {{ $gateway->name }} نهائياً" title="حذف نهائي">
                                                    <x-icon name="trash" class="h-4 w-4" />
                                                </button>
                                            @else
                                                <button type="button" disabled aria-disabled="true" aria-label="لا يمكن حذف بوابة الدفع {{ $gateway->name }} نهائياً لوجود محاولات دفع أو أحداث ويب هوك محفوظة" title="لا يمكن الحذف النهائي لوجود محاولات دفع أو أحداث ويب هوك محفوظة" class="grid h-8 w-8 cursor-not-allowed place-items-center rounded-lg border border-transparent text-muted-foreground/40 opacity-50">
                                                    <x-icon name="trash" class="h-4 w-4" />
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
            @if ($items->hasPages())
                <div class="border-t border-border">{{ $items->links('vendor.pagination.dashboard') }}</div>
            @endif
        @endif
    </x-ui.card>

    <x-dashboard.confirmation-dialog title-id="trash-confirm-title">
        <h3 id="trash-confirm-title" class="text-base font-bold text-foreground" x-text="confirm.action === 'restore' ? 'تأكيد الاستعادة' : 'تأكيد الحذف النهائي'"></h3>
        <p class="mt-2 text-xs leading-5 text-muted-foreground">
            <span x-text="confirm.action === 'restore' ? 'سيتم استعادة السجل وإعادته إلى القائمة النشطة: ' : 'سيتم حذف السجل نهائياً ولا يمكن التراجع عن هذا الإجراء: '"></span>
            <span class="font-semibold text-foreground" x-text="confirm.label"></span>
        </p>
        <p class="mt-2 text-[11px] font-semibold text-muted-foreground">نوع السجل: <span x-text="confirm.typeLabel"></span></p>

        <p x-show="confirm.action === 'force-delete'" x-cloak class="mt-2 rounded-lg border border-destructive/30 bg-destructive/5 p-2.5 text-xs font-semibold leading-5 text-destructive">
            قد يمنع النظام الحذف النهائي تلقائياً عند وجود سجلات مرتبطة. بالنسبة للطلبات ستُحذف سجلات منتجات الطلب المرتبطة، وبالنسبة للمنتجات ستُحذف صورة المنتج إن وجدت.
        </p>

        <x-slot:actions>
            <x-ui.button :flat="true" type="button" variant="secondary" size="md" @click="closeConfirm()" x-bind:disabled="confirm.processing">إلغاء</x-ui.button>
            <x-ui.button :flat="true" type="button" variant="primary" size="md" x-show="confirm.action === 'restore'" x-cloak @click="confirmAction()" x-bind:disabled="confirm.processing" wire:loading.attr="disabled" wire:target="runAction">
                <span x-show="!confirm.processing" class="inline-flex items-center gap-2"><x-icon name="rotate-ccw" class="h-4 w-4" /> تأكيد الاستعادة</span>
                <span x-show="confirm.processing" x-cloak class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /> جار الاستعادة...</span>
            </x-ui.button>
            <x-ui.button :flat="true" type="button" variant="danger" size="md" x-show="confirm.action === 'force-delete'" x-cloak @click="confirmAction()" x-bind:disabled="confirm.processing" wire:loading.attr="disabled" wire:target="runAction">
                <span x-show="!confirm.processing" class="inline-flex items-center gap-2"><x-icon name="trash" class="h-4 w-4" /> تأكيد الحذف النهائي</span>
                <span x-show="confirm.processing" x-cloak class="inline-flex items-center gap-2"><x-ui.spinner class="h-4 w-4" /> جار الحذف النهائي...</span>
            </x-ui.button>
        </x-slot:actions>
    </x-dashboard.confirmation-dialog>
</div>
