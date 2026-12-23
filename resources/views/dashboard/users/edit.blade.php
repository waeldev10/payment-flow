@extends('layouts.dashboard')

@section('title', 'تعديل مستخدم')

@section('content')

    <div class="space-y-6">

        <x-ui.page-header title="تعديل مستخدم">

            <x-ui.button :flat="true" :href="route('dashboard.users.index', request()->only(['q', 'role', 'tab']))" variant="secondary" size="md">

                <x-icon name="arrow-right" class="h-4 w-4" />
                العودة للمستخدمين

            </x-ui.button>

        </x-ui.page-header>

        <div class="grid gap-6 lg:grid-cols-3">
            <livewire:dashboard.users.edit :user="$user" :filters="request()->only(['q', 'role', 'tab'])" />

            <div class="space-y-6">
                <x-ui.card :flat="true" class="p-5">
                    <h2 class="text-sm font-bold text-foreground">ملاحظات الأمان</h2>
                    <ul class="mt-3 space-y-2.5 text-[11px] leading-5 text-muted-foreground">
                        <li class="flex items-start gap-2">
                            <x-icon name="check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-success" />
                            <span>يمكن تحديث البريد الإلكتروني بشرط عدم استخدامه من حساب آخر.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <x-icon name="check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-success" />
                            <span>لا يمكن تغيير دور حسابك الحالي من هذا النموذج.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <x-icon name="check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-success" />
                            <span>يمكن تعديل أدوار الحسابات الأخرى مع استمرار حماية آخر مدير نشط في النظام.</span>
                        </li>
                    </ul>
                </x-ui.card>
            </div>
        </div>
    </div>
@endsection
