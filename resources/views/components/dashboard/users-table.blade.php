@props(['users', 'deleted' => false, 'filters' => [], 'filtered' => false])

<div class="ui-scrollbar overflow-x-auto">
    <table class="min-w-[940px] w-full border-separate border-spacing-0 text-center text-sm">
        <thead class="rounded-xl border border-border bg-surface">
            <tr class="bg-surface">
                <th scope="col" class="w-14 whitespace-nowrap border-y border-border first:border-s last:border-e px-4 py-3.5 text-center text-xs font-bold text-foreground">#</th>
                <th scope="col" class="whitespace-nowrap border-y border-border first:border-s last:border-e px-5 py-3.5 text-start text-xs font-bold text-foreground">الاسم</th>
                <th scope="col" class="whitespace-nowrap border-y border-border first:border-s last:border-e px-5 py-3.5 text-center text-xs font-bold text-foreground">البريد الإلكتروني</th>
                <th scope="col" class="whitespace-nowrap border-y border-border first:border-s last:border-e px-5 py-3.5 text-center text-xs font-bold text-foreground">الدور</th>
                <th scope="col" class="whitespace-nowrap border-y border-border first:border-s last:border-e px-5 py-3.5 text-center text-xs font-bold text-foreground">تاريخ الانضمام</th>
                @if ($deleted)
                    <th scope="col" class="whitespace-nowrap border-y border-border first:border-s last:border-e px-5 py-3.5 text-center text-xs font-bold text-foreground">تاريخ الحذف</th>
                @endif
                <th scope="col" class="whitespace-nowrap border-y border-border first:border-s last:border-e px-5 py-3.5 text-center text-xs font-bold text-foreground">الإجراءات</th>
            </tr>
        </thead>

        <tbody>
            @forelse ($users as $user)
                <tr wire:key="user-{{ $user->id }}" class="border-b border-border/70 transition-colors last:border-0 hover:bg-muted/40">
                    <td class="w-14 whitespace-nowrap px-4 py-3.5 text-center align-middle text-xs font-semibold tabular-nums text-muted-foreground">
                        {{ ($users->firstItem() ?? 1) + $loop->index }}
                    </td>

                    <td class="whitespace-nowrap px-5 py-3.5 text-start align-middle">
                        <div class="flex items-center justify-start gap-3">
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-primary/10 text-xs font-bold text-primary" aria-hidden="true">
                                {{ mb_substr($user->name, 0, 1) }}
                            </span>
                            <p class="text-sm font-semibold text-foreground">{{ $user->name }}</p>
                        </div>
                    </td>

                    <td class="whitespace-nowrap px-5 py-3.5 text-center align-middle text-xs text-muted-foreground">
                        <span dir="ltr" class="inline-block">{{ $user->email }}</span>
                    </td>

                    <td class="whitespace-nowrap px-5 py-3.5 text-center align-middle">
                        <x-ui.status-badge :status="$user->role->value" />
                    </td>

                    <td class="whitespace-nowrap px-5 py-3.5 text-center align-middle text-xs text-muted-foreground">
                        {{ $user->created_at?->format('Y/m/d') }}
                    </td>

                    @if ($deleted)
                        <td class="whitespace-nowrap px-5 py-3.5 text-center align-middle text-xs text-muted-foreground">
                            {{ $user->deleted_at?->format('Y/m/d') }}
                        </td>
                    @endif

                    <td class="whitespace-nowrap px-5 py-3.5 text-center align-middle">
                        <div class="flex items-center justify-center gap-1.5">
                            @if ($deleted)
                                <div class="flex items-center justify-center gap-1.5">
                                    <button
                                        type="button"
                                        data-user-name="{{ $user->name }}"
                                        @click="$dispatch('user-action-requested', { action: 'restore', id: '{{ $user->id }}', name: $el.dataset.userName })"
                                        class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-border hover:bg-muted hover:text-foreground"
                                        aria-label="استعادة المستخدم"
                                        title="استعادة"
                                    >
                                        <x-icon name="rotate-ccw" class="h-4 w-4" />
                                    </button>

                                    @if (auth('admin')->id() !== $user->id)
                                        <button
                                            type="button"
                                            data-user-name="{{ $user->name }}"
                                            @click="$dispatch('user-action-requested', { action: 'force-delete', id: '{{ $user->id }}', name: $el.dataset.userName })"
                                            class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-destructive/75 transition-colors hover:border-destructive/20 hover:bg-destructive/10 hover:text-destructive"
                                            aria-label="حذف المستخدم نهائيا"
                                            title="حذف نهائي"
                                        >
                                            <x-icon name="trash" class="h-4 w-4" />
                                        </button>
                                    @endif
                                </div>
                            @else
                                <a
                                    href="{{ route('dashboard.users.edit', array_merge(['user' => $user->id], $filters)) }}"
                                    wire:navigate
                                    class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-border hover:bg-muted hover:text-foreground"
                                    aria-label="تعديل المستخدم"
                                    title="تعديل"
                                >
                                    <x-icon name="pencil" class="h-4 w-4" />
                                </a>

                                @if (auth('admin')->id() !== $user->id)
                                    <button
                                        type="button"
                                        data-user-name="{{ $user->name }}"
                                        @click="$dispatch('user-action-requested', { action: 'delete', id: '{{ $user->id }}', name: $el.dataset.userName })"
                                        class="grid h-8 w-8 place-items-center rounded-lg border border-transparent text-muted-foreground transition-colors hover:border-destructive/20 hover:bg-destructive/10 hover:text-destructive"
                                        aria-label="حذف المستخدم"
                                        title="حذف"
                                    >
                                        <x-icon name="trash" class="h-4 w-4" />
                                    </button>
                                @endif
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $deleted ? 7 : 6 }}" class="px-5 py-8">
                        <x-ui.empty-state
                            icon="users"
                            :title="$filtered ? 'لا يوجد مستخدمون مطابقون للبحث أو التصفية' : ($deleted ? 'لا يوجد مستخدمون محذوفون' : 'لا يوجد مستخدمون')"
                            :description="$filtered ? 'جرب تغيير البحث أو خيارات التصفية.' : null"
                        />
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
