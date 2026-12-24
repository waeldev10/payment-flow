@props([
    'order',
    'context',
])

<livewire:orders.actions
    :order-id="$order->id"
    :context="$context"
    :key="$context.'-order-actions-'.$order->id"
/>
