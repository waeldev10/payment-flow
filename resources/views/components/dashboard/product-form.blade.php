@props([
    'cancelRoute',
    'submitLabel',
    'submitIcon',
    'processingLabel',
    'currentImageUrl' => null,
    'slugPreview',
    'image' => null,
])

<form
    wire:submit="save"
    x-data="{
        previewUrl: null,
        selectImage(event) {
            this.releasePreview();
            const file = event.target.files?.[0];

            if (file) {
                this.previewUrl = URL.createObjectURL(file);
            }
        },
        clearPreview() {
            this.releasePreview();
            if (this.$refs.imageInput) {
                this.$refs.imageInput.value = '';
            }
        },
        releasePreview() {
            if (this.previewUrl) {
                URL.revokeObjectURL(this.previewUrl);
                this.previewUrl = null;
            }
        },
        destroy() {
            this.releasePreview();
        },
    }"
    class="space-y-6"
>
    <div class="grid gap-6 lg:grid-cols-3">
        <x-ui.card :flat="true" class="p-5 sm:p-6 lg:col-span-2">
            <div class="mb-5">
                <h2 class="text-base font-bold text-foreground">معلومات المنتج</h2>
                <p class="mt-1 text-xs text-muted-foreground">أدخل بيانات المنتج التي ستظهر في لوحة التحكم والمتجر.</p>
            </div>
            <x-dashboard.product-fields :slug-preview="$slugPreview" />
        </x-ui.card>

        <aside class="space-y-6">
            <x-ui.card :flat="true" class="p-5">
                <div class="flex items-start gap-3">
                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary" aria-hidden="true">
                        <x-icon name="package" class="h-4 w-4" />
                    </span>
                    <div>
                        <h2 class="text-sm font-bold text-foreground">صورة المنتج</h2>
                        <p class="mt-1 text-[11px] leading-5 text-muted-foreground">اختر صورة واضحة بصيغة JPEG أو PNG أو GIF أو WebP، حتى 5 ميغابايت.</p>
                    </div>
                </div>

                <div class="mt-4 overflow-hidden rounded-xl border border-dashed border-border bg-background/60">
                    <img x-show="previewUrl" x-bind:src="previewUrl" alt="معاينة الصورة المختارة" class="aspect-square w-full bg-muted object-cover" x-cloak>
                    @if ($currentImageUrl)
                        <img x-show="!previewUrl" src="{{ $currentImageUrl }}" alt="صورة المنتج الحالية" class="aspect-square w-full bg-muted object-cover">
                    @else
                        <div x-show="!previewUrl" class="grid aspect-square place-items-center text-muted-foreground" aria-hidden="true">
                            <div class="text-center">
                                <x-icon name="package" class="mx-auto h-9 w-9" />
                                <span class="mt-2 block text-xs">لم تُحدد صورة</span>
                            </div>
                        </div>
                    @endif
                </div>

                @if ($image)
                    <div class="mt-3 flex min-w-0 items-center justify-between gap-3 rounded-lg bg-muted/60 px-3 py-2">
                        <span class="min-w-0 truncate text-xs font-medium text-foreground" dir="auto" title="{{ $image->getClientOriginalName() }}">{{ $image->getClientOriginalName() }}</span>
                        <button type="button" x-on:click="clearPreview()" wire:click="removeImage" wire:loading.attr="disabled" wire:target="image,removeImage" class="shrink-0 text-xs font-semibold text-destructive hover:underline disabled:opacity-50" aria-label="إزالة الصورة المختارة">
                            إزالة
                        </button>
                    </div>
                @elseif ($currentImageUrl)
                    <p class="mt-2 text-[11px] text-muted-foreground">ستبقى الصورة الحالية ما لم تختر صورة بديلة.</p>
                @endif

                <input id="product_image" x-ref="imageInput" x-on:change="selectImage($event)" type="file" accept="image/jpeg,image/png,image/gif,image/webp" wire:model="image" class="sr-only">
                <label for="product_image" wire:loading.class="pointer-events-none opacity-60" wire:target="image" class="mt-3 flex min-h-10 w-full cursor-pointer items-center justify-center gap-2 rounded-lg border border-border bg-surface px-3 py-2 text-xs font-semibold text-foreground transition-colors hover:bg-muted focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-ring">
                    <x-icon name="plus" class="h-4 w-4" />
                    <span>{{ $image || $currentImageUrl ? 'استبدال الصورة' : 'اختيار صورة' }}</span>
                </label>
                <span wire:loading.inline-flex wire:target="image" class="mt-2 items-center gap-1.5 text-[11px] text-muted-foreground">
                    <x-ui.spinner class="h-3.5 w-3.5" /> جارٍ رفع الصورة...
                </span>
                @error('image') <p class="mt-2 text-[11px] font-medium text-destructive">{{ $message }}</p> @enderror
            </x-ui.card>

            <x-ui.card :flat="true" class="p-5">
                <div class="flex items-center gap-2">
                    <x-icon name="info" class="h-4 w-4 text-primary" />
                    <h2 class="text-sm font-bold text-foreground">ملاحظات المنتجات</h2>
                </div>
                <ul class="mt-3 space-y-2 text-xs leading-6 text-muted-foreground">
                    <li>السعر يُحفظ بأصغر وحدة لعملة USD.</li>
                    <li>تظهر المنتجات النشطة فقط في المتجر.</li>
                    <li>حذف المنتج مؤقت ويمكن استعادته لاحقاً.</li>
                </ul>
            </x-ui.card>
        </aside>
    </div>

    <x-ui.card :flat="true" class="flex flex-wrap items-center justify-end gap-3 p-4">
        <x-ui.button :flat="true" :href="$cancelRoute" variant="secondary">إلغاء</x-ui.button>
        <x-ui.button :flat="true" type="submit" wire:loading.attr="disabled" wire:target="save,image">
            <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="save" class="inline-flex items-center gap-2">
                <x-icon :name="$submitIcon" class="h-4 w-4" /> {{ $submitLabel }}
            </span>
            <span wire:loading.inline-flex wire:target="save" class="inline-flex items-center gap-2">
                <x-ui.spinner class="h-4 w-4" /> {{ $processingLabel }}
            </span>
        </x-ui.button>
    </x-ui.card>
</form>
