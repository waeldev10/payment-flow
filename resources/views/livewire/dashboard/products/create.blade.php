<x-dashboard.product-form
    :cancel-route="route('dashboard.products.index')"
    submit-label="إنشاء المنتج"
    submit-icon="plus"
    processing-label="جارٍ الإنشاء..."
    :image="$image"
    :slug-preview="$slugPreview"
/>
