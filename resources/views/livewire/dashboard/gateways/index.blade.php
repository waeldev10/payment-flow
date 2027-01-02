<div class="space-y-6">
    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <x-dashboard.stat-card title="إجمالي البوابات" :value="$this->statistics['total']" icon="credit-card" />
        <x-dashboard.stat-card title="مفعّلة" :value="$this->statistics['active']" icon="check-circle" trend-tone="success" />
        <x-dashboard.stat-card title="جاهزة للإعداد" :value="$this->statistics['ready']" icon="shield-check" trend-tone="info" />
        <x-dashboard.stat-card title="محاولات الدفع" :value="$this->statistics['attempts']" icon="activity" />
    </div>

    @if (session('success'))
        <div role="status" class="rounded-xl border border-success/20 bg-success/10 px-4 py-3 text-sm text-success">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="rounded-xl border border-destructive/20 bg-destructive/10 px-4 py-3 text-sm text-destructive">{{ $errors->first() }}</div>
    @endif

    @if ($this->gateways->isEmpty())
        <x-ui.empty-state icon="credit-card" title="لا توجد بوابات دفع مسجلة" description="ستظهر البوابات المسجلة في النظام هنا." />
    @else
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($this->gateways as $summary)
                @php($gateway = $summary->gateway)
                <x-ui.card :flat="true" class="flex h-full flex-col gap-5 p-5" wire:key="gateway-{{ $gateway->id }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="truncate text-base font-bold text-foreground">{{ $gateway->name }}</h2>
                            <p class="mt-1 text-xs text-muted-foreground" dir="ltr">{{ $gateway->code }}</p>
                        </div>
                        <x-ui.status-badge :status="$gateway->is_active ? 'active' : 'inactive'" />
                    </div>

                    <div class="space-y-3 text-sm">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-muted-foreground">حالة الإعداد</span>
                            <span class="font-semibold {{ $summary->configurationReady ? 'text-success' : 'text-warning' }}">{{ $summary->configurationReady ? 'جاهزة' : 'تحتاج إعداداً' }}</span>
                        </div>
                        <div>
                            <p class="mb-1 text-xs font-semibold text-muted-foreground">وسائل الدفع</p>
                            <p class="text-foreground">{{ $summary->paymentMethods === [] ? 'غير متاحة' : implode('، ', $summary->paymentMethods) }}</p>
                        </div>
                        <div>
                            <p class="mb-1 text-xs font-semibold text-muted-foreground">العملات المدعومة</p>
                            <p class="text-foreground" dir="ltr">{{ $summary->currencies === [] ? '—' : implode(' · ', $summary->currencies) }}</p>
                        </div>
                        @if (! $summary->configurationReady)
                            <div class="rounded-lg bg-muted px-3 py-2 text-xs leading-5 text-muted-foreground">
                                <p>{{ $summary->adapterAvailable ? 'تحقق من إعدادات البيئة الآمنة للبوابة:' : 'لا يوجد موصل دفع متاح لهذه البوابة.' }}</p>
                                @if ($summary->adapterAvailable && $summary->configurationIssues !== [])
                                    <ul class="mt-1 list-inside list-disc">
                                        @foreach ($summary->configurationIssues as $issue)
                                            <li>{{ __('payments.configuration_issues.'.$issue) }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        @endif
                    </div>

                    <div class="mt-auto flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
                        <a href="{{ route('dashboard.gateways.webhooks', ['gateway' => $gateway->id]) }}" class="text-xs font-semibold text-link hover:underline">عرض الأحداث ({{ $gateway->webhook_events_count }})</a>

                        <div class="flex flex-wrap items-center gap-2">
                            <x-ui.button :flat="true" :href="route('dashboard.gateways.edit', $gateway)" variant="secondary" size="sm">
                                <x-icon name="pencil" class="h-3.5 w-3.5" />
                                تعديل
                            </x-ui.button>

                            <livewire:dashboard.gateways.toggle
                                :gateway-id="$gateway->getKey()"
                                :is-active="$gateway->is_active"
                                :gateway-name="$gateway->name"
                                wire:key="gateway-toggle-{{ $gateway->id }}"
                            />
                        </div>
                    </div>
                </x-ui.card>
            @endforeach
        </div>
        @if ($this->gateways->hasPages())
            <div>{{ $this->gateways->links('vendor.pagination.dashboard') }}</div>
        @endif
    @endif
</div>
