<?php

test('returns a successful response', function () {
    $response = $this->get('/');

    $response->assertOk();
});

test('keeps the home page product section concise and presents how it works as numbered steps', function () {
    $this->get('/')
        ->assertOk()
        ->assertDontSee('تصفح المنتجات الفعالة المتاحة للشرا')
        ->assertSee('sm:grid-cols-3 sm:gap-6')
        ->assertSee('dir="ltr">01</span>', false)
        ->assertSee('inset-x-[16.6667%] top-6', false)
        ->assertSee('sm:items-center sm:gap-5 sm:py-0 sm:text-center', false)
        ->assertSee('dashboardDateTime(', false)
        ->assertSee('عرض تاريخ اليوم والوقت');
});
