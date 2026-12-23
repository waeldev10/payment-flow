<?php

namespace App\Livewire\Storefront\Products;

use App\Models\Product;
use App\Services\Dashboard\Products\ListProductsService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'sort', except: 'newest')]
    public string $sort = 'newest';

    #[Locked]
    public int $visibleProductsCount = 10;

    public function updatedSearch(): void
    {
        $this->validateOnly('search', ['search' => ['nullable', 'string', 'max:255']]);
        $this->visibleProductsCount = 10;
        $this->resetPage();
        unset($this->products);
    }

    public function applyFilters(string $sort): void
    {
        $validated = Validator::make(
            ['sort' => $sort],
            [
                'sort' => ['required', 'string', 'in:newest,oldest,price_asc,price_desc'],
            ],
        )->validate();

        $this->sort = $validated['sort'];
        $this->visibleProductsCount = 10;
        $this->resetPage();
        unset($this->products);
    }

    public function clearFilters(): void
    {
        $this->resetValidation();
        $this->search = '';
        $this->sort = 'newest';
        $this->visibleProductsCount = 10;
        $this->resetPage();
        unset($this->products);
    }

    public function loadMore(): void
    {
        if (! $this->products->hasMorePages()) {
            return;
        }

        $this->visibleProductsCount += 10;
        $this->resetPage();
        unset($this->products);
    }

    /**
     * @return LengthAwarePaginator<int, Product>
     */
    #[Computed]
    public function products(): LengthAwarePaginator
    {
        return app(ListProductsService::class)->handle(
            search: trim($this->search),
            isActive: true,
            sort: in_array($this->sort, ['newest', 'oldest', 'price_asc', 'price_desc'], true) ? $this->sort : 'newest',
            perPage: $this->visibleProductsCount,
        );
    }

    public function render(): View
    {
        return view('livewire.storefront.products.index');
    }
}
