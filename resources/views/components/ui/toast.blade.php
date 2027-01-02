@php
    $toastInitial = [];
    $toastKey = 0;
    $pushToast = function ($item) use (&$toastInitial, &$toastKey) {
        if (! is_array($item)) {
            return;
        }

        $message = trim((string) ($item['message'] ?? ''));

        if ($message === '') {
            return;
        }

        $type = (string) ($item['type'] ?? 'info');

        if (! in_array($type, ['success', 'error', 'warning', 'info'], true)) {
            $type = 'info';
        }

        $toastInitial[] = [
            'key' => 'initial-'.++$toastKey,
            'type' => $type,
            'title' => ($item['title'] ?? null) !== null ? (string) $item['title'] : null,
            'message' => $message,
            'duration' => is_numeric($item['duration'] ?? null) ? (int) $item['duration'] : 4500,
            'leaving' => false,
            'timer' => null,
        ];
    };

    foreach ((array) session('toasts', []) as $flashed) {
        $pushToast($flashed);
    }

    if (session()->has('toast')) {
        $pushToast(session('toast'));
    }

    if (session()->has('status')) {
        $pushToast(['type' => 'success', 'title' => null, 'message' => session('status')]);
    }
@endphp

<div
    x-data="{
        toasts: @js($toastInitial),
        push(detail) {
            const d = detail || {};
            const message = String(d.message || '').trim();

            if (!message) {
                return;
            }

            const allowed = ['success', 'error', 'warning', 'info'];
            const type = allowed.includes(d.type) ? d.type : 'info';
            const duration = Number(d.duration);
            const toast = {
                key: Date.now().toString(36) + Math.random().toString(36).slice(2),
                type: type,
                title: d.title ? String(d.title) : null,
                message: message,
                duration: Number.isFinite(duration) ? Math.min(Math.max(duration, 2000), 12000) : 4500,
                leaving: false,
                timer: null,
            };

            this.toasts.push(toast);

            if (this.toasts.length > 5) {
                this.remove(this.toasts[0].key);
            }

            this.schedule(toast);
        },
        schedule(toast) {
            if (toast.timer) {
                clearTimeout(toast.timer);
            }

            toast.timer = setTimeout(() => this.dismiss(toast.key), toast.duration || 4500);
        },
        dismiss(key) {
            const toast = this.toasts.find((item) => item.key === key);

            if (!toast || toast.leaving) {
                return;
            }

            toast.leaving = true;
            setTimeout(() => this.remove(key), 180);
        },
        remove(key) {
            const index = this.toasts.findIndex((item) => item.key === key);

            if (index === -1) {
                return;
            }

            if (this.toasts[index].timer) {
                clearTimeout(this.toasts[index].timer);
            }

            this.toasts.splice(index, 1);
        },
    }"
    x-init="toasts.forEach((toast) => schedule(toast))"
    @toast.window="push($event.detail)"
    class="pointer-events-none fixed inset-x-0 top-3 z-[80] flex flex-col items-center gap-2 px-4 sm:top-5"
    role="region"
    aria-label="التنبيهات"
    aria-live="polite"
>
    <template x-for="toast in toasts" :key="toast.key">
        <div
            x-show="!toast.leaving"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 -translate-y-2 scale-95"
            x-transition:enter-end="opacity-100 translate-y-0 scale-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 translate-y-0 scale-100"
            x-transition:leave-end="opacity-0 -translate-y-2 scale-95"
            :role="toast.type === 'error' ? 'alert' : 'status'"
            class="pointer-events-auto flex w-full max-w-sm items-start gap-2.5 rounded-2xl border border-border bg-surface p-3 text-foreground shadow-lg"
        >
            <span
                class="grid h-8 w-8 shrink-0 place-items-center rounded-full"
                :class="toast.type === 'success' ? 'bg-success/15 text-success' : (toast.type === 'error' ? 'bg-destructive/15 text-destructive' : (toast.type === 'warning' ? 'bg-warning/15 text-warning' : 'bg-info/15 text-info'))"
                aria-hidden="true"
            >
                <span x-show="toast.type === 'success'"><x-icon name="check-circle" class="h-4 w-4" /></span>
                <span x-show="toast.type === 'error'" x-cloak><x-icon name="x-circle" class="h-4 w-4" /></span>
                <span x-show="toast.type === 'warning'" x-cloak><x-icon name="alert-circle" class="h-4 w-4" /></span>
                <span x-show="toast.type === 'info'" x-cloak><x-icon name="info" class="h-4 w-4" /></span>
            </span>

            <span class="min-w-0 flex-1 pt-0.5">
                <span x-show="toast.title" x-text="toast.title" class="block truncate text-sm font-semibold text-foreground"></span>
                <span x-text="toast.message" class="block text-xs leading-relaxed text-muted-foreground"></span>
            </span>

            <button
                type="button"
                @click="dismiss(toast.key)"
                aria-label="إغلاق التنبيه"
                class="grid h-7 w-7 shrink-0 place-items-center rounded-full text-muted-foreground hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
            >
                <x-icon name="x" class="h-3.5 w-3.5" />
            </button>
        </div>
    </template>
</div>
