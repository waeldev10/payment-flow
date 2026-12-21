@php
    $year = now()->year;
@endphp

<footer class="border-t border-border bg-surface/60">

    <div class="mx-auto grid max-w-7xl gap-10 px-4 py-12 sm:px-6 md:grid-cols-2 lg:grid-cols-4 lg:gap-8 lg:px-8 lg:py-14">

        <div class="md:col-span-2">
            <x-brand.logo />

            <p class="mt-4 max-w-md text-sm leading-7 text-muted-foreground">
                Payment Flow واجهة متجر عربية بسيطة تجمع عرض المنتجات وإنشاء الطلبات ومتابعة المدفوعات عبر عدة بوابات في مكان واحد
            </p>
        </div>

        <nav aria-label="روابط التنقل" class="text-sm">
            <h2 class="text-xs font-bold tracking-wide text-foreground">التنقل</h2>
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
            <h2 class="text-xs font-bold tracking-wide text-foreground">الحساب</h2>
            <ul class="mt-4 space-y-2.5">
                <li>
                    <a href="{{ route('login') }}" class="rounded text-muted-foreground transition-colors hover:text-foreground">تسجيل الدخول</a>
                </li>
                <li>
                    <a href="{{ route('register') }}" class="rounded text-muted-foreground transition-colors hover:text-foreground">إنشاء حساب</a>
                </li>
                <li>
                    <a href="{{ route('profile.show') }}" class="rounded text-muted-foreground transition-colors hover:text-foreground">الملف الشخصي</a>
                </li>
            </ul>
        </nav>
    </div>

    <div class="border-t border-border">
        <div class="mx-auto flex max-w-7xl flex-col gap-2 px-4 py-5 text-xs text-muted-foreground sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
            <p>&copy; {{ $year }} Payment Flow. جميع الحقوق محفوظة</p>
            <p>واجهة عربية لرحلة الطلب والدفع عبر عدة بوابات</p>
        </div>
    </div>
</footer>
