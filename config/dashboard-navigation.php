<?php

return [

    [
        'label' => 'الرئيسية',
        'items' => [
            [
                'label' => 'لوحة التحكم',
                'route' => 'dashboard.index',
                'icon' => 'layout-dashboard',
                'active' => ['dashboard.index'],
                'navigate' => true,
            ],
        ],
    ],

    [
        'label' => 'المنتجات',
        'items' => [
            [
                'label' => 'جميع المنتجات',
                'route' => 'dashboard.products.index',
                'icon' => 'package',
                'active' => ['dashboard.products.index'],
                'navigate' => true,
            ],
            [
                'label' => 'إضافة منتج',
                'route' => 'dashboard.products.create',
                'icon' => 'package-plus',
                'active' => ['dashboard.products.create'],
                'navigate' => true,
            ],
        ],
    ],

    [
        'label' => 'المبيعات',
        'items' => [
            [
                'label' => 'الطلبات',
                'route' => 'dashboard.orders.index',
                'icon' => 'shopping-bag',
                'active' => ['dashboard.orders.*'],
                'navigate' => true,
            ],
            [
                'label' => 'المدفوعات',
                'route' => 'dashboard.payments.index',
                'icon' => 'credit-card',
                'active' => ['dashboard.payments.*'],
                'navigate' => true,
            ],
            [
                'label' => 'الاسترداد',
                'route' => 'dashboard.refunds.index',
                'icon' => 'rotate-ccw',
                'active' => ['dashboard.refunds.*'],
                'navigate' => true,
            ],
        ],
    ],

    [
        'label' => 'إعدادات الدفع',
        'items' => [
            [
                'label' => 'بوابات الدفع',
                'route' => 'dashboard.gateways.index',
                'icon' => 'wallet',
                'active' => ['dashboard.gateways.index'],
                'navigate' => true,
            ],
            [
                'label' => 'أحداث الويب هوك',
                'route' => 'dashboard.gateways.webhooks',
                'icon' => 'webhook',
                'active' => ['dashboard.gateways.webhooks'],
                'navigate' => true,
            ],
        ],
    ],

    [
        'label' => 'المستخدمون',
        'items' => [
            [
                'label' => 'جميع المستخدمين',
                'route' => 'dashboard.users.index',
                'icon' => 'users',
                'active' => ['dashboard.users.index', 'dashboard.users.edit'],
                'navigate' => true,
            ],
            [
                'label' => 'إضافة مستخدم',
                'route' => 'dashboard.users.create',
                'icon' => 'user-plus',
                'active' => ['dashboard.users.create'],
                'navigate' => true,
            ],
        ],
    ],

    [
        'label' => 'الحساب',
        'items' => [
            [
                'label' => 'ملفي الشخصي',
                'route' => 'dashboard.profile.show',
                'icon' => 'user-cog',
                'active' => ['dashboard.profile.*'],
                'navigate' => true,
            ],
            [
                'label' => 'الإشعارات',
                'route' => 'dashboard.notifications.index',
                'icon' => 'bell',
                'active' => ['dashboard.notifications.*'],
                'navigate' => true,
            ],
            [
                'label' => 'الإعدادات',
                'route' => 'dashboard.settings',
                'icon' => 'settings',
                'active' => ['dashboard.settings'],
                'navigate' => true,
            ],
            [
                'label' => 'سلة المحذوفات',
                'route' => 'dashboard.trash.index',
                'icon' => 'trash',
                'active' => ['dashboard.trash.*'],
                'navigate' => true,
            ],
        ],
    ],

];
