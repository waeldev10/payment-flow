@props(['status' => 'pending', 'label' => null, 'flat' => false])

@php
    $statuses = [
        'pending' => ['label' => 'قيد الانتظار', 'tone' => 'warning'],
        'processing' => ['label' => 'قيد المعالجة', 'tone' => 'info'],
        'succeeded' => ['label' => 'ناجح', 'tone' => 'success'],
        'paid' => ['label' => 'مدفوع', 'tone' => 'success'],
        'failed' => ['label' => 'فشل', 'tone' => 'danger'],
        'cancelled' => ['label' => 'ملغي', 'tone' => 'neutral'],
        'expired' => ['label' => 'منتهي', 'tone' => 'neutral'],
        'partially_refunded' => ['label' => 'مسترد جزئي', 'tone' => 'info'],
        'refunded' => ['label' => 'مسترد', 'tone' => 'primary'],
        'active' => ['label' => 'مفعل', 'tone' => 'success'],
        'inactive' => ['label' => 'غير مفعل', 'tone' => 'neutral'],
        'processed' => ['label' => 'تمت المعالجة', 'tone' => 'success'],
        'ignored' => ['label' => 'تم التجاهل', 'tone' => 'neutral'],
        'customer' => ['label' => 'عميل', 'tone' => 'info'],
        'admin' => ['label' => 'مدير', 'tone' => 'accent'],
    ];

    $tone = $statuses[$status]['tone'] ?? 'neutral';

    $tones = [
        'success' => ['bg-success/10 text-success', 'ring-success/20', 'border-success/20'],
        'warning' => ['bg-warning/10 text-warning', 'ring-warning/20', 'border-warning/20'],
        'danger' => ['bg-destructive/10 text-destructive', 'ring-destructive/20', 'border-destructive/20'],
        'info' => ['bg-info/10 text-info', 'ring-info/20', 'border-info/20'],
        'primary' => ['bg-primary/10 text-primary', 'ring-primary/20', 'border-primary/20'],
        'accent' => ['bg-accent/15 text-accent-foreground dark:text-accent', 'ring-accent/30', 'border-accent/30'],
        'neutral' => ['bg-muted text-muted-foreground', 'ring-border', 'border-border'],
    ];

    $toneClasses = $tones[$tone] ?? $tones['neutral'];
    $outline = $flat
        ? ''
        : 'ring-1 ring-inset ' . $toneClasses[1];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold ' . $outline . ' ' . $toneClasses[0]]) }}>
    <span class="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true"></span>
    {{ $label ?? ($statuses[$status]['label'] ?? $status) }}
</span>
