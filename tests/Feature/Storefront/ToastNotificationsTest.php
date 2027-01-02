<?php

it('renders flashed server toasts with stable keys and timer state', function () {
    $this->withSession([
        'toasts' => [
            ['type' => 'error', 'message' => 'حدث خطأ أثناء الحفظ.'],
        ],
        'toast' => [
            'type' => 'success',
            'title' => 'تم الحفظ',
            'message' => 'تم حفظ التغييرات بنجاح.',
        ],
    ])->get(route('products.index'))
        ->assertOk()
        ->assertSee('initial-1', false)
        ->assertSee('initial-2', false)
        ->assertSee('leaving', false)
        ->assertSee('حدث خطأ أثناء الحفظ.')
        ->assertSee('تم الحفظ')
        ->assertSee('تم حفظ التغييرات بنجاح.');
});
