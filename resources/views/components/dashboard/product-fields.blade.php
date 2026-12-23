<div x-data="{ is_active: $wire.entangle('is_active').live }" class="space-y-5">
    <div>
        <x-ui.label for="product_name">اسم المنتج</x-ui.label>
        <x-ui.input id="product_name" name="name" wire:model.live.debounce.300ms="name" maxlength="255" class="mt-2" :error="$errors->has('name')" />
        @error('name') <p class="mt-1.5 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
    </div>

    <div class="grid gap-5 sm:grid-cols-2">
        <div>
            <x-ui.label for="product_price">السعر</x-ui.label>
            <x-ui.input id="product_price" name="price" type="text" inputmode="decimal" dir="ltr" wire:model="price" placeholder="0.00" class="mt-2 text-start" :error="$errors->has('price')" />
            <p class="mt-1 text-[11px] text-muted-foreground">أدخل السعر بوحدته الرئيسية، مثل 25.50.</p>
            @error('price') <p class="mt-1.5 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
        </div>
        <div>
            <x-ui.label for="product_currency">العملة</x-ui.label>
            <x-ui.input id="product_currency" value="USD" readonly aria-describedby="product_currency_help" class="mt-2 cursor-not-allowed bg-muted/50 text-muted-foreground" />
            <p id="product_currency_help" class="mt-1 text-[11px] text-muted-foreground">تُحفظ المنتجات بعملة USD.</p>
        </div>
    </div>

    <div class="rounded-xl border border-border bg-background/50 p-3">
        <x-ui.toggle model="is_active" label="منتج نشط" description="المنتجات النشطة فقط تظهر في المتجر." />
        @error('is_active') <p class="mt-2 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
    </div>

    <div>
        <x-ui.label for="product_slug">الرابط المختصر</x-ui.label>
        <x-ui.input id="product_slug" value="{{ $slugPreview }}" readonly dir="ltr" class="mt-2 cursor-not-allowed bg-muted/50 text-start text-muted-foreground" />
        <p class="mt-1 text-[11px] text-muted-foreground">يُحدث الرابط تلقائياً من اسم المنتج.</p>
    </div>

    <div>
        <x-ui.label for="product_description">الوصف</x-ui.label>
        <textarea id="product_description" name="description" rows="6" maxlength="10000" wire:model="description" class="mt-2 block w-full rounded-xl border border-border bg-surface px-3.5 py-2.5 text-sm text-foreground placeholder:text-muted-foreground/70 focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring/20"></textarea>
        @error('description') <p class="mt-1.5 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
    </div>
</div>
