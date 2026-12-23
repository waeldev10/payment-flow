<?php

namespace App\Livewire\Dashboard\Products;

use App\Models\Product;
use App\Models\User;
use App\Services\Dashboard\Products\NotifyProductActivity;
use App\Services\Dashboard\Products\SaveProductService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Create extends Component
{
    use WithFileUploads;

    public string $name = '';

    public string $description = '';

    public string $price = '';

    public bool $is_active = true;

    public ?TemporaryUploadedFile $image = null;

    public function mount(): void
    {
        $this->authorizeForUser($this->admin(), 'create', Product::class);
    }

    public function save(SaveProductService $service, NotifyProductActivity $notifier): void
    {
        $admin = $this->admin();
        $this->authorizeForUser($admin, 'create', Product::class);

        $validated = $this->validate($this->rules());

        try {
            $product = $service->handle(
                data: [
                    'name' => trim($validated['name']),
                    'description' => $validated['description'] !== '' ? $validated['description'] : null,
                    'price' => $validated['price'],
                    'currency' => (string) config('payment.default_currency', 'USD'),
                    'is_active' => $validated['is_active'],
                ],
                creator: $admin,
                image: $this->image,
            );
            $notifier->dispatch($product, $admin, 'created', (string) Str::ulid());
        } catch (\Throwable $exception) {
            report($exception);
            $this->dispatch('toast', type: 'error', title: 'تعذر إنشاء المنتج', message: 'حدث خطأ أثناء حفظ المنتج. حاول مرة أخرى.');

            return;
        }

        session()->flash('toast', [
            'type' => 'success',
            'title' => 'تم الإنشاء',
            'message' => 'تم إنشاء المنتج بنجاح.',
        ]);

        $this->redirect(route('dashboard.products.index'), navigate: true);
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
        return view('livewire.dashboard.products.create', [
            'slugPreview' => app(SaveProductService::class)->suggestSlug($this->name),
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
