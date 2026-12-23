@props([
    'options' => [],
    'value' => '',
    'model' => null,
    'placeholder' => 'اختر...',
    'error' => false,
])

@php
    $normalizedOptions = [];

    foreach ($options as $optionValue => $label) {
        $normalizedOptions[] = [
            'value' => (string) $optionValue,
            'label' => (string) $label,
        ];
    }

    $selectedValue = (string) ($value ?? '');
    $currentLabel = $placeholder;

    foreach ($normalizedOptions as $option) {
        if ($option['value'] === $selectedValue) {
            $currentLabel = $option['label'];
            break;
        }
    }

    $wireModel = $model
        ?? $attributes->get('wire:model')
        ?? $attributes->get('wire:model.live');

    $triggerId = $attributes->get('id');
    $ariaLabel = $attributes->get('aria-label');
    $rootAttributes = $attributes->except(['id', 'name', 'aria-label', 'wire:model', 'wire:model.live']);
@endphp

<div
    x-data="{
        open: false,
        value: @if ($wireModel) $wire.entangle(@js($wireModel)) @else @js($selectedValue) @endif,
        options: @js($normalizedOptions),
        placeholder: @js($placeholder),
        activeIndex: -1,
        get selectedIndex() {
            return this.options.findIndex((option) => option.value === String(this.value ?? ''));
        },
        get selectedLabel() {
            const index = this.selectedIndex;

            return index >= 0 ? this.options[index].label : this.placeholder;
        },
        toggle() {
            if (this.open) {
                this.close();
                return;
            }

            this.openMenu();
        },
        openMenu() {
            this.open = true;
            const selected = this.selectedIndex;
            this.activeIndex = selected >= 0 ? selected : (this.options.length > 0 ? 0 : -1);
            this.$nextTick(() => this.scrollActiveIntoView());
        },
        close(refocus = false) {
            this.open = false;
            this.activeIndex = -1;

            if (refocus) {
                this.$nextTick(() => this.$refs.trigger?.focus());
            }
        },
        select(optionValue) {
            this.value = optionValue;
            this.close(true);
        },
        move(delta) {
            if (!this.open) {
                this.openMenu();
                return;
            }

            const count = this.options.length;

            if (count === 0) {
                return;
            }

            const current = this.activeIndex >= 0 ? this.activeIndex : this.selectedIndex;

            if (current < 0) {
                this.activeIndex = delta > 0 ? 0 : count - 1;
            } else {
                this.activeIndex = (current + delta + count) % count;
            }

            this.$nextTick(() => this.scrollActiveIntoView());
        },
        goTo(index) {
            if (this.options.length === 0) {
                return;
            }

            this.activeIndex = Math.max(0, Math.min(index, this.options.length - 1));
            this.$nextTick(() => this.scrollActiveIntoView());
        },
        chooseActive() {
            if (this.open && this.options[this.activeIndex]) {
                this.select(this.options[this.activeIndex].value);
            }
        },
        scrollActiveIntoView() {
            const activeOption = this.$refs.list?.querySelector('[data-active=\'true\']');
            activeOption?.scrollIntoView({ block: 'nearest' });
        },
        isSelected(optionValue) {
            return String(this.value ?? '') === optionValue;
        },
    }"
    x-modelable="value"
    x-id="['select-options']"
    @keydown.escape.stop.prevent="close(true)"
    @click.outside="close()"
    {{ $rootAttributes->merge(['class' => 'relative']) }}
>
    <button
        type="button"
        @if ($triggerId) id="{{ $triggerId }}" @endif
        x-ref="trigger"
        @click="toggle()"
        @keydown.arrow-down.prevent="move(1)"
        @keydown.arrow-up.prevent="move(-1)"
        @keydown.home.prevent="goTo(0)"
        @keydown.end.prevent="goTo(options.length - 1)"
        @keydown.enter.prevent="open ? chooseActive() : openMenu()"
        @keydown.space.prevent="open ? chooseActive() : openMenu()"
        @keydown.tab="close()"
        aria-haspopup="listbox"
        x-bind:aria-expanded="open ? 'true' : 'false'"
        x-bind:aria-controls="$id('select-options')"
        aria-invalid="{{ $error ? 'true' : 'false' }}"
        @if (filled($ariaLabel)) aria-label="{{ $ariaLabel }}" @endif
        class="ui-select-trigger flex h-9 w-full items-center justify-between gap-2 rounded-lg border bg-surface px-2.5 text-start text-sm font-medium text-foreground transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring/20"
    >
        <span class="min-w-0 truncate" x-text="selectedLabel">{{ $currentLabel }}</span>
        <span
            class="grid h-5 w-5 shrink-0 place-items-center rounded-md transition-all duration-150"
            x-bind:class="open ? 'rotate-180 text-primary' : 'text-muted-foreground'"
        >
            <x-icon name="chevron-down" class="h-3.5 w-3.5" />
        </span>
    </button>

    <div
        x-show="open"
        x-cloak
        x-ref="list"
        x-bind:id="$id('select-options')"
        role="listbox"
        tabindex="-1"
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 -translate-y-1"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 -translate-y-1"
        class="dropdown-surface ui-scrollbar absolute inset-x-0 z-50 mt-1.5 flex max-h-64 flex-col gap-2 overflow-y-auto rounded-xl bg-surface p-2"
    >
        <template x-for="(option, index) in options" :key="option.value">
            <button
                type="button"
                role="option"
                tabindex="-1"
                x-bind:aria-selected="isSelected(option.value) ? 'true' : 'false'"
                x-bind:data-selected="isSelected(option.value) ? 'true' : 'false'"
                x-bind:data-active="index === activeIndex ? 'true' : 'false'"
                @click="select(option.value)"
                @mouseenter="activeIndex = index"
                class="ui-select-option flex w-full shrink-0 items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-start text-sm transition-colors"
            >
                <span
                    class="min-w-0 truncate"
                    x-bind:class="isSelected(option.value) ? 'font-semibold' : 'font-medium'"
                    x-text="option.label"
                ></span>
                <span
                    x-show="isSelected(option.value)"
                    x-cloak
                    class="grid h-5 w-5 shrink-0 place-items-center rounded-full bg-primary/10 text-primary"
                >
                    <x-icon name="check" class="h-3.5 w-3.5" />
                </span>
            </button>
        </template>
    </div>
</div>
