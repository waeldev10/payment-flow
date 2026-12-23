<x-dashboard.product-form
    :cancel-route="route('dashboard.products.show', $productId)"
    submit-label="حفظ التعديلات"
    submit-icon="check"
    processing-label="جارٍ الحفظ..."
    :image="$image"
    :slug-preview="$slugPreview"
    :current-image-url="$currentImageUrl"
/>
