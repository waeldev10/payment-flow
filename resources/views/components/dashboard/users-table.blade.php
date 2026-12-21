@props(['users' => []])

<div class="ui-scrollbar overflow-x-auto">
    <table class="min-w-[900px] w-full text-start text-sm">
        <thead>
            <tr class="border-b border-border text-[11px] font-semibold text-muted-foreground">
                <th scope="col" class="px-5 py-3 text-start">الاسم</th>
                <th scope="col" class="px-5 py-3 text-start">البريد الإلكتروني</th>
                <th scope="col" class="px-5 py-3 text-start">الدور</th>
                <th scope="col" class="px-5 py-3 text-start">الحالة</th>
                <th scope="col" class="px-5 py-3 text-start">تاريخ الانضمام</th>
                <th scope="col" class="px-5 py-3 text-end">الإجراءات</th>
            </tr>
        </thead>

        <tbody>
            @foreach ($users as $user)
                <tr class="transition-colors hover:bg-muted/40">
                    <td class="whitespace-nowrap px-5 py-3.5">
                        <div class="flex items-center gap-3">
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-primary/10 text-xs font-bold text-primary" aria-hidden="true">
                                {{ mb_substr($user['name'], 0, 1) }}
                            </span>
                            <p class="text-sm font-semibold text-foreground">{{ $user['name'] }}</p>
                        </div>
                    </td>

                    <td class="whitespace-nowrap px-5 py-3.5 text-xs text-muted-foreground" dir="ltr">{{ $user['email'] }}</td>

                    <td class="whitespace-nowrap px-5 py-3.5">
                        <x-ui.status-badge :flat="true" :status="$user['role']" />
                    </td>

                    <td class="whitespace-nowrap px-5 py-3.5">
                        <x-ui.status-badge :flat="true" :status="$user['status']" />
                    </td>

                    <td class="whitespace-nowrap px-5 py-3.5 text-xs text-muted-foreground">
                        {{ $user['created_at'] }}
                    </td>

                    <td class="px-5 py-3.5">
                        <div class="flex items-center justify-end gap-1">
                            <button type="button" class="grid h-8 w-8 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground" aria-label="عرض المستخدم" title="عرض">
                                <x-icon name="eye" class="h-4 w-4" />
                            </button>
                            <button type="button" class="grid h-8 w-8 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground" aria-label="تعديل المستخدم" title="تعديل">
                                <x-icon name="pencil" class="h-4 w-4" />
                            </button>
                            <button type="button" class="grid h-8 w-8 place-items-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground" aria-label="خيارات إضافية" title="المزيد">
                                <x-icon name="more-horizontal" class="h-4 w-4" />
                            </button>
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
