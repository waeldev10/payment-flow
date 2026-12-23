<?php

namespace App\Livewire\Dashboard\Products;

use App\Models\Product;
use App\Models\User;
use App\Services\Dashboard\Products\NotifyProductActivity;
use App\Services\Dashboard\Products\SaveProductService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Edit extends Component
{
    use WithFileUploads;

    #[Locked]
    public string $productId = '';

    public string $name = '';

    public string $description = '';

    public string $price = '';

    public bool $is_active = true;

    public ?TemporaryUploadedFile $image = null;

    public function mount(Product $product): void
    {
        $this->authorizeForUser($this->admin(), 'update', $product);
        $this->productId = (string) $product->getKey();
        $this->name = $product->name;
        $this->description = $product->description ?? '';
        $this->price = intdiv($product->price, 100).'.'.str_pad((string) ($product->price % 100), 2, '0', STR_PAD_LEFT);
        $this->is_active = $product->is_active;
    }

    public function save(SaveProductService $service, NotifyProductActivity $notifier): void
    {
        $product = Product::query()->where('created_by', $this->admin()->getKey())->findOrFail($this->productId);
        $admin = $this->admin();
        $this->authorizeForUser($admin, 'update', $product);

        $validated = $this->validate($this->rules());

        try {
            $product = $service->handle(
                data: [
                    'name' => trim($validated['name']),
                    'description' => $validated['description'] !== '' ? $validated['description'] : null,
                    'price' => $validated['price'],
                    'currency' => $product->currency,
                    'is_active' => $validated['is_active'],
                ],
                creator: $admin,
                product: $product,
                image: $this->image,
            );
            $notifier->dispatch($product, $admin, 'updated', (string) Str::ulid());
        } catch (\Throwable $exception) {
            report($exception);
            $this->dispatch('toast', type: 'error', title: 'تعذر حفظ المنتج', message: 'حدث خطأ أثناء حفظ المنتج. حاول مرة أخرى.');

            return;
        }

        session()->flash('toast', [
            'type' => 'success',
            'title' => 'تم الحفظ',
            'message' => 'تم تحديث بيانات المنتج بنجاح.',
        ]);

        $this->redirect(route('dashboard.products.show', $product), navigate: true);
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'price' => ['required', 'string', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/'],
            'is_active' => ['required', 'boolean'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
        ];
    }

    public function render(): View
    {
        $product = Product::query()->where('created_by', $this->admin()->getKey())->findOrFail($this->productId);

        return view('livewire.dashboard.products.edit', [
            'slugPreview' => app(SaveProductService::class)->suggestSlug($this->name, $product),
            'currentImageUrl' => filled($product->image) ? Storage::disk('public')->url($product->image) : null,
        ]);
    }

    public function removeImage(): void
    {
        $this->image = null;
        $this->resetValidation('image');
    }

    public function updatedImage(): void
    {
        $this->validateOnly('image', ['image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120']]);
    }

    private function admin(): User
    {
        $user = Auth::guard('admin')->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }
}
