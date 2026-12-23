@extends('layouts.dashboard')

@section('title', 'إضافة مستخدم')

@section('content')

    <div class="space-y-6">

        <x-ui.page-header title="إضافة مستخدم">

            <x-ui.button :flat="true" :href="route('dashboard.users.index')" variant="secondary" size="md">

                <x-icon name="arrow-right" class="h-4 w-4" />
                العودة للمستخدمين

            </x-ui.button>

        </x-ui.page-header>

        <div class="grid gap-6 lg:grid-cols-3">
            <livewire:dashboard.users.create />

            <div class="space-y-6">
                <x-ui.card :flat="true" class="p-5">
                    <h2 class="text-sm font-bold text-foreground">دليل الأدوار</h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">ملخص صلاحيات كل دور في لوحة التحكم.</p>

                    <ul class="mt-4 space-y-4">
                        <li class="flex items-start gap-3">
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-muted text-muted-foreground" aria-hidden="true">
                                <x-icon name="user" class="h-4 w-4" />
                            </span>
                            <div>
                                <p class="text-sm font-semibold text-foreground">عميل</p>
                                <p class="mt-0.5 text-[11px] leading-5 text-muted-foreground">إدارة ملفه الشخصي واستعراض طلباته ومدفوعاته فقط.</p>
                            </div>
                        </li>

                        <li class="flex items-start gap-3">
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary" aria-hidden="true">
                                <x-icon name="shield-check" class="h-4 w-4" />
                            </span>
                            <div>
                                <p class="text-sm font-semibold text-foreground">مدير</p>
                                <p class="mt-0.5 text-[11px] leading-5 text-muted-foreground">وصول كامل للوحة التحكم: المنتجات، الطلبات، المدفوعات، البوابات، والمستخدمين.</p>
                            </div>
                        </li>
                    </ul>
                </x-ui.card>

                <x-ui.card :flat="true" class="p-5">
                    <h2 class="text-sm font-bold text-foreground">ملاحظات الأمان</h2>
                    <ul class="mt-3 space-y-2.5 text-[11px] leading-5 text-muted-foreground">
                        <li class="flex items-start gap-2">
                            <x-icon name="check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-success" />
                            <span>كلمات المرور تخزن مشفرة ولا تعرض بعد الإنشاء.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <x-icon name="check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-success" />
                            <span>الحسابات المحذوفة تحفظ حذفا ناعما ويمكن استعادتها من قائمة المحذوفين.</span>
                        </li>
                    </ul>
                </x-ui.card>
            </div>
        </div>
    </div>
@endsection
