<?php

namespace App\Notifications;

class ProductActivityNotification extends ApplicationNotification
{
    public function __construct(
        public string $productId,
        public string $productName,
        public string $operation,
        public string $eventId,
        public string $actorId,
        public string $actorName,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        [$title, $message, $icon, $tone, $route, $routeParameters] = match ($this->operation) {
            'created' => ['إضافة منتج', "أضاف {$this->actorName} المنتج: {$this->productName}.", 'package', 'success', 'dashboard.products.show', ['product' => $this->productId]],
            'updated' => ['تحديث منتج', "حدّث {$this->actorName} المنتج: {$this->productName}.", 'package', 'info', 'dashboard.products.show', ['product' => $this->productId]],
            'deleted' => ['حذف منتج', "نقل {$this->actorName} المنتج إلى المحذوفات: {$this->productName}.", 'trash', 'warning', 'dashboard.products.index', ['tab' => 'deleted']],
            'restored' => ['استعادة منتج', "استعاد {$this->actorName} المنتج: {$this->productName}.", 'rotate-ccw', 'success', 'dashboard.products.show', ['product' => $this->productId]],
            'permanently_deleted' => ['حذف منتج نهائياً', "حذف {$this->actorName} المنتج نهائياً: {$this->productName}.", 'trash', 'warning', 'dashboard.products.index', []],
            default => ['تحديث منتج', "حدث تغيير للمنتج: {$this->productName}.", 'package', 'info', 'dashboard.products.index', []],
        };

        return $this->payload([
            'product_id' => $this->productId,
            'product_name' => $this->productName,
            'actor_id' => $this->actorId,
            'actor_name' => $this->actorName,
            'operation' => $this->operation,
            'event_id' => $this->eventId,
            'title' => $title,
            'message' => $message,
            'icon' => $icon,
            'tone' => $tone,
            'route' => $route,
            'route_parameters' => $routeParameters,
        ]);
    }
}
