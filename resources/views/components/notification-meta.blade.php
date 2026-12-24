@props(['notification'])

@php
    $data = $notification->data ?? [];
    $operations = [
        'created' => 'إنشاء',
        'soft_delete' => 'حذف',
        'restored' => 'استعادة',
        'permanent_delete' => 'حذف نهائي',
        'updated' => 'تحديث',
    ];
    $operation = $operations[$data['operation'] ?? ''] ?? ($data['title'] ?? 'إشعار');
    $unread = $notification->unread();
@endphp

<span class="mt-2 flex flex-wrap items-center gap-1.5 text-[11px] text-muted-foreground">
    <span class="rounded-full border px-2 py-0.5 font-semibold {{ $unread ? 'border-warning/25 bg-warning/10 text-warning' : 'border-border bg-muted text-muted-foreground' }}">
        {{ $unread ? 'غير مقروء' : 'مقروء' }}
    </span>
    <span>{{ $operation }}</span>
    @if (! empty($data['order_number']))
        <span dir="ltr">{{ $data['order_number'] }}</span>
    @elseif (! empty($data['user_name']))
        <span>{{ $data['user_name'] }}</span>
    @endif
    <span>{{ $notification->created_at?->locale('ar')->translatedFormat('j F Y - h:i A') }}</span>
</span>
