@props(['error' => false, 'wrapperClass' => ''])

<div x-data="{ show: false }" dir="ltr" class="relative {{ $wrapperClass }}">
    <x-ui.input
        {{ $attributes->merge(['class' => 'pe-11 text-start']) }}
        type="password"
        x-bind:type="show ? 'text' : 'password'"
        :error="$error"
    />

    <button
        type="button"
        x-on:click="show = !show"
        class="absolute inset-y-1.5 end-1.5 grid w-9 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
        :aria-label="show ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور'"
        :aria-pressed="show ? 'true' : 'false'"
        :title="show ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور'"
    >
        <span x-show="!show"><x-icon name="eye" class="h-[18px] w-[18px]" /></span>
        <span x-show="show" x-cloak><x-icon name="eye-off" class="h-[18px] w-[18px]" /></span>
    </button>
</div>
