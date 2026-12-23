<?php

namespace App\Livewire\Dashboard\Products;

use App\Models\Product;
use App\Models\User;
use App\Services\Dashboard\Products\DeleteProductService;
use App\Services\Dashboard\Products\ForceDeleteProductService;
use App\Services\Dashboard\Products\ListProductsService;
use App\Services\Dashboard\Products\NotifyProductActivity;
use App\Services\Dashboard\Products\RestoreProductService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use RuntimeException;

class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'tab', except: 'all')]
    public string $tab = 'all';

    #[Url(as: 'status', except: '')]
    public string $status = '';

    #[Url(as: 'sort', except: 'newest')]
    public string $sort = 'newest';

    public function mount(): void
    {
        $this->authorizeForUser($this->admin(), 'viewAny', Product::class);
        $this->tab = in_array($this->tab, ['all', 'deleted'], true) ? $this->tab : 'all';
    }

    public function updatedSearch(): void
    {
        $this->validateOnly('search', ['search' => ['nullable', 'string', 'max:255']]);
        $this->resetProductPages();
        unset($this->products);
    }

    public function updatedTab(): void
    {
        if (! in_array($this->tab, ['all', 'deleted'], true)) {
            $this->tab = 'all';
        }

        unset($this->products);
    }

    public function applyFilters(string $status, string $sort): void
    {
        $validated = Validator::make(
            ['status' => $status, 'sort' => $sort],
            [
                'status' => ['present', 'string', Rule::in(['', 'active', 'inactive'])],
                'sort' => ['required', 'string', 'in:newest,oldest,price_asc,price_desc'],
            ],
        )->validate();

        $this->status = $validated['status'];
        $this->sort = $validated['sort'];
        $this->resetProductPages();
        unset($this->products);
    }

    public function clearFilters(): void
    {
        $this->resetValidation();
        $this->search = '';
        $this->status = '';
        $this->sort = 'newest';
        $this->resetProductPages();
        unset($this->products);
    }

    public function deleteProduct(string $productId, DeleteProductService $service, NotifyProductActivity $notifier): void
    {
        $productId = $this->validatedProductId($productId);
        $product = Product::query()->where('created_by', $this->admin()->getKey())->findOrFail($productId);
        $this->authorizeForUser($this->admin(), 'delete', $product);

        try {
            $service->handle($product, $this->admin());
            $notifier->dispatch($product, $this->admin(), 'deleted', (string) Str::ulid());
        } catch (\Throwable $exception) {
            report($exception);
            $this->dispatch('toast', type: 'error', title: 'تعذر حذف المنتج', message: 'حدث خطأ أثناء حذف المنتج. حاول مرة أخرى.');

            return;
        }

        unset($this->products, $this->statistics);
        $this->dispatch('toast', type: 'success', title: 'تم الحذف', message: 'تم نقل المنتج إلى قائمة المحذوفات.');
    }

    public function restoreProduct(string $productId, RestoreProductService $service, NotifyProductActivity $notifier): void
    {
        $productId = $this->validatedProductId($productId);
        $product = Product::onlyTrashed()->where('created_by', $this->admin()->getKey())->findOrFail($productId);
        $this->authorizeForUser($this->admin(), 'restore', $product);

        try {
            $service->handle($product, $this->admin());
            $product->refresh();
            $notifier->dispatch($product, $this->admin(), 'restored', (string) Str::ulid());
        } catch (\Throwable $exception) {
            report($exception);
            $this->dispatch('toast', type: 'error', title: 'تعذرت استعادة المنتج', message: 'حدث خطأ أثناء استعادة المنتج. حاول مرة أخرى.');

            return;
        }

        unset($this->products, $this->statistics);
        $this->dispatch('toast', type: 'success', title: 'تمت الاستعادة', message: 'تمت استعادة المنتج بنجاح.');
    }

    public function forceDeleteProduct(string $productId, ForceDeleteProductService $service, NotifyProductActivity $notifier): void
    {
        $productId = $this->validatedProductId($productId);
        $product = Product::onlyTrashed()->where('created_by', $this->admin()->getKey())->findOrFail($productId);
        $this->authorizeForUser($this->admin(), 'forceDelete', $product);

        try {
            $imageRemoved = $service->handle($product, $this->admin());
            $notifier->dispatch($product, $this->admin(), 'permanently_deleted', (string) Str::ulid());
        } catch (\Throwable $exception) {
            report($exception);
            $this->dispatch('toast', type: 'error', title: 'تعذر الحذف النهائي', message: 'حدث خطأ أثناء حذف المنتج نهائيا. حاول مرة أخرى.');

            return;
        }

        unset($this->products, $this->statistics);

        if (! $imageRemoved) {
            $this->dispatch('toast', type: 'warning', title: 'تم الحذف مع تنبيه', message: 'تم حذف المنتج نهائيا، لكن تعذر حذف ملف صورته.');

            return;
        }

        $this->dispatch('toast', type: 'success', title: 'تم الحذف النهائي', message: 'تم حذف المنتج نهائيا.');
    }

    public function toggleProduct(string $productId, NotifyProductActivity $notifier): void
    {
        $productId = $this->validatedProductId($productId);
        $product = Product::query()->where('created_by', $this->admin()->getKey())->findOrFail($productId);
        $this->authorizeForUser($this->admin(), 'update', $product);
        try {
            if (! $product->update(['is_active' => ! $product->is_active])) {
                throw new RuntimeException('Unable to update product status.');
            }
            $notifier->dispatch($product, $this->admin(), 'updated', (string) Str::ulid());
        } catch (\Throwable $exception) {
            report($exception);
            $this->dispatch('toast', type: 'error', title: 'تعذر تحديث الحالة', message: 'حدث خطأ أثناء تحديث حالة المنتج. حاول مرة أخرى.');

            return;
        }

        unset($this->products, $this->statistics);
        $message = $product->is_active ? 'تم تفعيل المنتج.' : 'تم إلغاء تفعيل المنتج.';
        $this->dispatch('toast', type: 'success', title: 'تم تحديث الحالة', message: $message);
    }

    /**
     * @return LengthAwarePaginator<int, Product>
     */
    #[Computed]
    public function products(): LengthAwarePaginator
    {
        return app(ListProductsService::class)->handle(
            owner: $this->admin(),
            search: trim($this->search),
            isActive: match ($this->status) {
                'active' => true,
                'inactive' => false,
                default => null,
            },
            sort: in_array($this->sort, ['newest', 'oldest', 'price_asc', 'price_desc'], true) ? $this->sort : 'newest',
            trashed: $this->tab === 'deleted',
            perPage: 10,
            pageName: $this->tab === 'deleted' ? 'deletedProductsPage' : 'allProductsPage',
        );
    }

    /**
     * @return array{total: int, active: int, inactive: int, deleted: int}
     */
    #[Computed]
    public function statistics(): array
    {
        $counts = Product::withTrashed()
            ->where('created_by', $this->admin()->getKey())
            ->selectRaw('COUNT(CASE WHEN deleted_at IS NULL THEN 1 END) as total')
            ->selectRaw('COUNT(CASE WHEN deleted_at IS NULL AND is_active = 1 THEN 1 END) as active')
            ->selectRaw('COUNT(CASE WHEN deleted_at IS NULL AND is_active = 0 THEN 1 END) as inactive')
            ->selectRaw('COUNT(CASE WHEN deleted_at IS NOT NULL THEN 1 END) as deleted')
            ->first();

        return [
            'total' => (int) $counts?->total,
            'active' => (int) $counts?->active,
            'inactive' => (int) $counts?->inactive,
            'deleted' => (int) $counts?->deleted,
        ];
    }

    public function render(): View
    {
        return view('livewire.dashboard.products.index');
    }

    private function admin(): User
    {
        $user = Auth::guard('admin')->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }

    private function validatedProductId(string $productId): string
    {
        return Validator::make(
            ['productId' => $productId],
            ['productId' => ['required', 'ulid']],
        )->validate()['productId'];
    }

    private function resetProductPages(): void
    {
        $this->resetPage('allProductsPage');
        $this->resetPage('deletedProductsPage');
    }
}
