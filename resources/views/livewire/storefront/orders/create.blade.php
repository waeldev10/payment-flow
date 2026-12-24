<div
    x-data="{
        quantity: @js(max(1, min(100, (int) old('quantity', $quantity)))),
        maxQuantity: 100,
        isGuest: @js(! auth('web')->check()),
        loginModal: false,
        decrement() {
            if (this.quantity > 1) {
                this.quantity = Number(this.quantity) - 1;
            }
        },
        increment() {
            if (this.quantity < this.maxQuantity) {
                this.quantity = Number(this.quantity) + 1;
            }
        },
        normalize() {
            let value = parseInt(this.quantity, 10);

            if (Number.isNaN(value) || value < 1) {
                value = 1;
            }

            if (value > this.maxQuantity) {
                value = this.maxQuantity;
            }

            this.quantity = value;
        },
        estimatedTotal() {
            const quantity = Math.max(1, Math.min(this.maxQuantity, parseInt(this.quantity, 10) || 1));

            return ((quantity * {{ (int) $product->price }}) / 100).toFixed(2) + ' {{ $product->currency }}';
        },
        handleOrderClick(event) {
            if (this.isGuest) {
                event.preventDefault();
                this.loginModal = true;
            }
        },
        submit(event) {
            if (this.isGuest) {
                event.preventDefault();
                this.loginModal = true;
            }
        },
    }"
    x-on:open-login-modal.window="loginModal = true"
    @keydown.escape.window="loginModal = false"
    class="border-t border-border pt-5"
>
    <form
        method="POST"
        action="{{ route('products.orders.store', $product->slug) }}"
        wire:submit="create"
        x-on:submit="submit($event)"
    >
        @csrf
        <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
        <label for="order_quantity" class="text-sm font-semibold text-foreground">الكمية</label>
        <div class="mt-2 flex flex-wrap items-center gap-3">
            <div dir="rtl" class="inline-flex h-11 items-center justify-center gap-1 rounded-full border border-input bg-surface p-1 transition-colors focus-within:border-ring focus-within:ring-2 focus-within:ring-ring/20">
                <button
                    type="button"
                    x-on:click="decrement()"
                    x-bind:disabled="quantity <= 1"
                    wire:loading.attr="disabled"
                    wire:target="create"
                    aria-label="تقليل الكمية"
                    title="تقليل الكمية"
                    class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-transparent text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-40"
                >
                    <x-icon name="minus" class="h-4 w-4" />
                </button>
                <input
                    id="order_quantity"
                    name="quantity"
                    type="number"
                    min="1"
                    max="100"
                    step="1"
                    wire:model="quantity"
                    x-model.number="quantity"
                    x-on:change="normalize()"
                    x-on:blur="normalize()"
                    wire:loading.attr="readonly"
                    wire:target="create"
                    required
                    aria-label="الكمية"
                    class="ui-quantity-input h-9 w-14 border-0 bg-transparent px-1 text-center text-sm font-semibold tabular-nums text-foreground focus:outline-none focus:ring-0 read-only:opacity-60"
                >
                <button
                    type="button"
                    x-on:click="increment()"
                    x-bind:disabled="quantity >= maxQuantity"
                    wire:loading.attr="disabled"
                    wire:target="create"
                    aria-label="زيادة الكمية"
                    title="زيادة الكمية"
                    class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-transparent text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-40"
                >
                    <x-icon name="plus" class="h-4 w-4" />
                </button>
            </div>
            <button
                type="submit"
                x-on:click="handleOrderClick($event)"
                wire:loading.attr="disabled"
                wire:target="create"
                class="inline-flex h-11 shrink-0 items-center justify-center gap-2 whitespace-nowrap rounded-lg bg-primary px-5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
            >
                <span wire:loading.remove.inline-flex wire:loading.class="is-loading-hidden" wire:target="create" class="inline-flex items-center gap-2">
                    <x-icon name="shopping-bag" class="h-4 w-4" /> اطلب الآن
                </span>
                <span wire:loading.inline-flex wire:target="create" class="inline-flex items-center gap-2">
                    <x-ui.spinner class="h-4 w-4" /> جار إنشاء الطلب...
                </span>
            </button>
        </div>
        <p class="mt-2 text-xs text-muted-foreground">
            الإجمالي التقديري:
            <span class="font-semibold tabular-nums text-foreground" x-text="estimatedTotal()"></span>
            — يتم احتساب السعر النهائي على الخادم.
        </p>
        @error('product') <p class="mt-2 text-xs font-medium text-destructive">{{ $message }}</p> @enderror
        @error('quantity') <p class="mt-2 text-xs font-medium text-destructive">{{ $message }}</p> @enderror
        @error('submission_key') <p class="mt-2 text-xs font-medium text-destructive">{{ $message }}</p> @enderror
    </form>

    <div
        x-show="loginModal"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="guest-order-login-title"
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
    >
        <div class="absolute inset-0 bg-black/50 backdrop-blur-sm dark:bg-black/80" x-on:click="loginModal = false" aria-hidden="true"></div>

        <div class="relative z-10 w-full max-w-sm rounded-2xl border border-white/40 bg-surface/95 p-5 shadow-xl backdrop-blur-2xl dark:border-white/15 dark:bg-surface/95">
            <div class="flex items-start justify-between gap-3">
                <div class="flex min-w-0 items-start gap-3">
                    <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary" aria-hidden="true">
                        <x-icon name="lock" class="h-5 w-5" />
                    </span>
                    <div class="min-w-0">
                        <h3 id="guest-order-login-title" class="text-base font-bold text-foreground">تسجيل الدخول مطلوب</h3>
                        <p class="mt-1.5 text-xs leading-5 text-muted-foreground">يرجى تسجيل الدخول إلى حسابك لإتمام الطلب.</p>
                    </div>
                </div>
                <button
                    type="button"
                    x-on:click="loginModal = false"
                    aria-label="إغلاق نافذة تسجيل الدخول"
                    title="إغلاق"
                    class="grid h-8 w-8 shrink-0 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                >
                    <x-icon name="x" class="h-4 w-4" />
                </button>
            </div>

            <div class="mt-5 flex flex-wrap items-center justify-end gap-2 text-end">
                <x-ui.button :flat="true" type="button" variant="secondary" size="md" x-on:click="loginModal = false">
                    إلغاء
                </x-ui.button>
                <x-ui.button :flat="true" :href="route('login')" size="md" x-on:click="loginModal = false">
                    <x-icon name="log-out" class="h-4 w-4 rotate-180" />
                    تسجيل الدخول
                </x-ui.button>
            </div>
        </div>
    </div>
</div>
