@props([
    'id',
    'label',
    'model' => null,
    'placeholder' => 'اختر التاريخ',
    'error' => false,
    'value' => '',
    'minDate' => null,
    'maxDate' => null,
])

@php
    $isError = (bool) $error;
    $selectedValue = (string) ($value ?? '');
    $wireModel = $attributes->get('wire:model') ?? $attributes->get('wire:model.live');
    $hasWireModel = $wireModel !== null && ! $attributes->has('x-model') && blank($model);
    $rootAttributes = $attributes->except(['id', 'name', 'aria-label', 'wire:model', 'wire:model.live']);
@endphp

<div class="min-w-0">
    <label for="{{ $id }}" class="mb-1.5 block text-[11px] font-semibold text-muted-foreground">{{ $label }}</label>

    <div
        x-data="datePicker({
            value: @if ($hasWireModel) $wire.entangle(@js($wireModel)) @else @js($selectedValue) @endif,
            placeholder: @js($placeholder),
        })"
        x-modelable="value"
        @if (! $attributes->has('x-model') && filled($model)) x-model="{{ $model }}" @endif
        data-min-date="{{ $minDate ?? '' }}"
        data-max-date="{{ $maxDate ?? '' }}"
        x-id="['date-picker-dialog']"
        @keydown.escape.stop.prevent="close(true)"
        @click.outside="close()"
        {{ $rootAttributes->merge(['class' => 'relative min-w-0']) }}
    >
        <button
            type="button"
            id="{{ $id }}"
            x-ref="trigger"
            @click="toggle()"
            @keydown.arrow-down.prevent="openMenu()"
            aria-haspopup="dialog"
            x-bind:aria-expanded="open ? 'true' : 'false'"
            x-bind:aria-controls="$id('date-picker-dialog')"
            aria-invalid="{{ $isError ? 'true' : 'false' }}"
            class="ui-date-picker-trigger flex h-9 w-full items-center rounded-lg border bg-surface pe-9 ps-9 text-start text-sm font-medium text-foreground transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring/20"
        >
            <span class="pointer-events-none absolute inset-y-0 start-3 grid place-items-center text-muted-foreground" aria-hidden="true">
                <x-icon name="calendar" class="h-4 w-4" />
            </span>
            <span
                class="min-w-0 flex-1 truncate"
                x-bind:class="displayValue ? 'text-foreground' : 'text-muted-foreground/75'"
                x-text="displayValue || placeholder"
            >{{ $placeholder }}</span>
        </button>

        <button
            x-show="value"
            x-cloak
            type="button"
            @click="clear()"
            aria-label="مسح التاريخ"
            title="مسح التاريخ"
            class="absolute inset-y-0 end-0 grid w-9 place-items-center rounded-e-lg text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
        >
            <x-icon name="x" class="h-3.5 w-3.5" />
        </button>

        <div
            x-show="open"
            x-cloak
            x-ref="dialog"
            x-bind:id="$id('date-picker-dialog')"
            role="dialog"
            aria-modal="false"
            aria-label="اختيار {{ $label }}"
            x-transition:enter="transition ease-out duration-150"
            x-transition:enter-start="opacity-0 -translate-y-1"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-100"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 -translate-y-1"
            class="dropdown-surface absolute start-0 z-50 mt-1.5 w-72 max-w-[calc(100vw-2rem)] rounded-xl bg-surface p-3"
        >
            <div class="flex items-center justify-between gap-2">
                <button
                    type="button"
                    @click="shiftMonth(-1)"
                    x-bind:disabled="! canGoPrevious"
                    aria-label="الشهر السابق"
                    class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border border-border/70 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:cursor-not-allowed disabled:opacity-30"
                >
                    <x-icon name="chevron-right" class="h-4 w-4" />
                </button>
                <p class="min-w-0 flex-1 text-center text-sm font-bold text-foreground" x-text="monthLabel" aria-live="polite"></p>
                <button
                    type="button"
                    @click="shiftMonth(1)"
                    x-bind:disabled="! canGoNext"
                    aria-label="الشهر التالي"
                    class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border border-border/70 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:cursor-not-allowed disabled:opacity-30"
                >
                    <x-icon name="chevron-left" class="h-4 w-4" />
                </button>
            </div>

            <div class="mt-3 grid grid-cols-7 gap-1 text-center text-[10px] font-semibold text-muted-foreground" aria-hidden="true">
                <template x-for="weekday in weekDays" :key="weekday">
                    <span x-text="weekday"></span>
                </template>
            </div>

            <div
                x-ref="grid"
                role="grid"
                aria-label="أيام الشهر"
                @keydown="onGridKeydown($event)"
                class="mt-1 grid grid-cols-7 gap-1"
            >
                <template x-for="day in days" :key="day.iso">
                    <button
                        type="button"
                        role="gridcell"
                        x-bind:data-date="day.iso"
                        x-bind:aria-label="day.label"
                        x-bind:aria-selected="day.isSelected ? 'true' : 'false'"
                        x-bind:aria-current="day.isToday ? 'date' : false"
                        x-bind:tabindex="day.isActive ? 0 : -1"
                        x-bind:disabled="day.disabled"
                        @click="select(day)"
                        x-bind:class="{
                            'bg-primary font-bold text-primary-foreground hover:bg-primary': day.isSelected,
                            'bg-primary/10 font-semibold text-primary ring-1 ring-inset ring-primary/25': day.isToday && ! day.isSelected,
                            'text-foreground hover:bg-muted': day.isCurrentMonth && ! day.isSelected && ! day.isToday,
                            'text-muted-foreground/50 hover:bg-muted/50': ! day.isCurrentMonth && ! day.isSelected,
                            'ring-2 ring-ring/30': day.isActive && ! day.isSelected,
                        }"
                        class="grid h-8 w-full place-items-center rounded-lg text-xs font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-35"
                    >
                        <span x-text="day.day"></span>
                    </button>
                </template>
            </div>

            <div class="mt-3 flex items-center justify-between gap-2 border-t border-border pt-3">
                <button
                    type="button"
                    @click="selectToday()"
                    x-bind:disabled="todayDisabled"
                    class="rounded-lg px-2 py-1.5 text-xs font-semibold text-primary transition-colors hover:bg-primary/5 disabled:cursor-not-allowed disabled:opacity-40"
                >
                    اليوم
                </button>
                <button
                    x-show="value"
                    x-cloak
                    type="button"
                    @click="clear()"
                    class="rounded-lg px-2 py-1.5 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                >
                    مسح التاريخ
                </button>
            </div>
        </div>
    </div>
</div>
