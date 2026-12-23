<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoProductSeeder extends Seeder
{
    public function run(): void
    {
        $adminId = User::query()
            ->where('role', UserRole::Admin->value)
            ->value('id');

        if ($adminId === null) {
            throw new \RuntimeException('Create an administrator before seeding demo products.');
        }

        $products = [
            ['name' => 'سماعات رأس لاسلكية فاخرة', 'slug' => 'demo-premium-wireless-headphones', 'description' => 'سماعات مريحة فوق الأذن بصوت واضح، وعزل للضوضاء، وبطارية تدوم طويلًا.', 'price' => 12900],
            ['name' => 'كوب سيراميك للاستخدام اليومي', 'slug' => 'demo-everyday-ceramic-mug', 'description' => 'كوب سيراميك متين بطبقة لامعة، مناسب للقهوة والشاي والاستخدام اليومي.', 'price' => 1800],
            ['name' => 'مكبر صوت بلوتوث محمول', 'slug' => 'demo-portable-bluetooth-speaker', 'description' => 'مكبر صوت صغير مقاوم للماء، بصوت متوازن يناسب الرحلات والاستماع في الهواء الطلق.', 'price' => 5499],
            ['name' => 'حقيبة ظهر كلاسيكية من القماش', 'slug' => 'demo-classic-canvas-backpack', 'description' => 'حقيبة عملية ومتينة للاستخدام اليومي، مع جيب مبطن للحاسوب المحمول وجيوب داخلية.', 'price' => 6800],
            ['name' => 'قارورة ماء من الفولاذ المقاوم للصدأ', 'slug' => 'demo-stainless-steel-water-bottle', 'description' => 'قارورة عازلة قابلة لإعادة الاستخدام تحافظ على برودة المشروبات وتناسب معظم الحقائب.', 'price' => 2600],
            ['name' => 'غطاء محبوك ناعم', 'slug' => 'demo-soft-knit-throw-blanket', 'description' => 'غطاء خفيف بنسيج أنيق يضيف الدفء والراحة إلى الأريكة أو كرسي القراءة.', 'price' => 4200],
            ['name' => 'طقم منظم للمكتب', 'slug' => 'demo-desk-organizer-set', 'description' => 'مجموعة من المنظمات العملية لترتيب الأقلام والقرطاسية ومستلزمات المكتب الصغيرة.', 'price' => 3200],
            ['name' => 'مصباح مكتب LED قابل للتعديل', 'slug' => 'demo-adjustable-led-desk-lamp', 'description' => 'مصباح موفر للطاقة برقبة مرنة وثلاث درجات إضاءة مريحة للعمل والقراءة.', 'price' => 3899],
            ['name' => 'محفظة جلدية للبطاقات', 'slug' => 'demo-leather-card-wallet', 'description' => 'محفظة يومية نحيفة بجيوب مرتبة للبطاقات وتصميم سهل الحمل.', 'price' => 3500],
            ['name' => 'حقيبة تسوق قطنية قابلة لإعادة الاستخدام', 'slug' => 'demo-reusable-cotton-tote-bag', 'description' => 'حقيبة قطنية قوية وقابلة للغسل، مناسبة للتسوق وحمل الكتب ومستلزمات اليوم.', 'price' => 1200],
        ];

        foreach ($products as $product) {
            Product::withTrashed()->firstOrCreate(
                ['slug' => $product['slug']],
                [
                    ...$product,
                    'created_by' => $adminId,
                    'currency' => 'USD',
                    'image' => null,
                    'is_active' => true,
                ],
            );
        }
    }
}
