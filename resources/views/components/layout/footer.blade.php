@php
    $year = now()->year;
@endphp

<footer class="mt-auto border-t border-border bg-surface/60">

    <div class="mx-auto grid max-w-7xl gap-8 px-4 py-10 sm:grid-cols-2 sm:px-6 lg:grid-cols-[2fr_1fr_1fr] lg:gap-10 lg:px-8">

        <div class="sm:col-span-2 lg:col-span-1">
            <x-brand.logo />

            <p class="mt-5 max-w-md text-sm leading-7 text-muted-foreground">
                Payment Flow واجهة متجر عربية بسيطة تجمع عرض المنتجات وإنشاء الطلبات ومتابعة المدفوعات عبر عدة بوابات في مكان واحد
            </p>
        </div>

        <nav aria-label="روابط التنقل" class="text-sm">
            <h2 class="text-sm font-bold text-foreground">التنقل</h2>
            <ul class="mt-4 space-y-2.5">
                <li>
                    <a href="{{ route('home') }}" class="rounded text-muted-foreground transition-colors hover:text-foreground">الرئيسية</a>
                </li>
                <li>
                    <a href="{{ route('home') }}#products" class="rounded text-muted-foreground transition-colors hover:text-foreground">المنتجات</a>
                </li>
                <li>
                    <a href="{{ route('home') }}#how" class="rounded text-muted-foreground transition-colors hover:text-foreground">كيف يعمل</a>
                </li>
            </ul>
        </nav>

        <nav aria-label="روابط الحساب" class="text-sm">
            <h2 class="text-sm font-bold text-foreground">الحساب</h2>
            <ul class="mt-4 space-y-2.5">
                @guest('web')
                    <li>
                        <a href="{{ route('login') }}" class="rounded text-muted-foreground transition-colors hover:text-foreground">تسجيل الدخول</a>
                    </li>
                    <li>
                        <a href="{{ route('register') }}" class="rounded text-muted-foreground transition-colors hover:text-foreground">إنشاء حساب</a>
                    </li>
                @else
                    <li>
                        <a href="{{ route('profile.show') }}" class="rounded text-muted-foreground transition-colors hover:text-foreground">الملف الشخصي</a>
                    </li>
                    <li>
                        <a href="{{ route('notifications.index') }}" class="rounded text-muted-foreground transition-colors hover:text-foreground">الإشعارات</a>
                    </li>
                @endguest
            </ul>
        </nav>
    </div>

    <div class="border-t border-border">
        <div class="mx-auto flex max-w-7xl flex-col gap-3 px-4 py-6 text-xs text-muted-foreground sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
            <p class="flex items-center gap-2">
                <span>&copy; {{ $year }}</span>
                <span class="font-semibold text-foreground">Payment Flow</span>
                <span class="text-foreground/50">·</span>
                <span>جميع الحقوق محفوظة</span>
            </p>
            <p class="text-foreground/50">واجهة عربية لرحلة الطلب والدفع عبر عدة بوابات</p>
        </div>
    </div>
</footer>
