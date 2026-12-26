<?php

namespace App\Livewire\Dashboard\Trash;

use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\Product;
use App\Models\User;
use App\Services\Dashboard\Payments\ForceDeletePaymentGatewayService;
use App\Services\Dashboard\Payments\RestorePaymentGatewayService;
use App\Services\Dashboard\Products\ForceDeleteProductService;
use App\Services\Dashboard\Products\NotifyProductActivity;
use App\Services\Dashboard\Products\RestoreProductService;
use App\Services\Dashboard\Trash\ListTrashService;
use App\Services\Dashboard\Users\ForceDeleteUserService;
use App\Services\Dashboard\Users\RestoreUserService;
use App\Services\Orders\ForceDeleteOrderService;
use App\Services\Orders\RestoreOrderService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

/**
 * @property-read array{
 *     items: LengthAwarePaginator<int, User|Product|Order|PaymentGateway>,
 *     counts: array{users: int, products: int, orders: int, gateways: int}
 * } $data
 */
class Index extends Component
{
    use WithPagination;

    /**
     * @var list<string>
     */
    private const TYPES = ['users', 'products', 'orders', 'gateways'];

    /**
     * @var list<string>
     */
    private const ACTIONS = ['restore', 'force-delete'];

    #[Url(as: 'type', except: 'products')]
    public string $type = 'products';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'from', except: '')]
    public string $dateFrom = '';

    #[Url(as: 'to', except: '')]
    public string $dateTo = '';

    public function mount(): void
    {
        $this->authorizeForUser($this->admin(), 'viewAny', User::class);

        if (! in_array($this->type, self::TYPES, true)) {
            $this->type = 'products';
        }

        $this->sanitizeDates();
    }

    public function updatedType(): void
    {
        if (! in_array($this->type, self::TYPES, true)) {
            $this->type = 'products';
        }

        $this->resetPage();
        unset($this->data);
    }

    public function updatedSearch(): void
    {
        $this->validateOnly('search', ['search' => ['nullable', 'string', 'max:255']]);
        $this->resetPage();
        unset($this->data);
    }

    public function applyFilters(string $dateFrom, string $dateTo): void
    {
        $dateFrom = trim($dateFrom);
        $dateTo = trim($dateTo);

        $rules = [
            'dateFrom' => ['nullable', 'date_format:Y-m-d'],
            'dateTo' => ['nullable', 'date_format:Y-m-d'],
        ];

        if ($dateFrom !== '') {
            $rules['dateTo'][] = 'after_or_equal:dateFrom';
        }

        $validated = Validator::make(
            ['dateFrom' => $dateFrom, 'dateTo' => $dateTo],
            $rules,
        )->validate();

        $this->dateFrom = $validated['dateFrom'] ?? '';
        $this->dateTo = $validated['dateTo'] ?? '';
        $this->resetPage();
        unset($this->data);
    }

    public function clearFilters(): void
    {
        $this->resetValidation();
        $this->search = '';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->resetPage();
        unset($this->data);
    }

    public function runAction(
        string $action,
        string $type,
        string $id,
        RestoreUserService $restoreUser,
        ForceDeleteUserService $forceDeleteUser,
        RestoreProductService $restoreProduct,
        ForceDeleteProductService $forceDeleteProduct,
        NotifyProductActivity $notifyProduct,
        RestoreOrderService $restoreOrder,
        ForceDeleteOrderService $forceDeleteOrder,
        RestorePaymentGatewayService $restoreGateway,
        ForceDeletePaymentGatewayService $forceDeleteGateway,
    ): void {
        $validated = Validator::make(
            ['action' => $action, 'type' => $type, 'id' => $id],
            [
                'action' => ['required', 'string', Rule::in(self::ACTIONS)],
                'type' => ['required', 'string', Rule::in(self::TYPES)],
                'id' => ['required', 'ulid'],
            ],
        )->validate();

        $actor = $this->admin();

        try {
            $message = match ($validated['action'].':'.$validated['type']) {
                'restore:users' => $this->restoreUser($validated['id'], $actor, $restoreUser),
                'force-delete:users' => $this->forceDeleteUser($validated['id'], $actor, $forceDeleteUser),
                'restore:products' => $this->restoreProduct($validated['id'], $actor, $restoreProduct, $notifyProduct),
                'force-delete:products' => $this->forceDeleteProduct($validated['id'], $actor, $forceDeleteProduct, $notifyProduct),
                'restore:orders' => $this->restoreOrder($validated['id'], $actor, $restoreOrder),
                'force-delete:orders' => $this->forceDeleteOrder($validated['id'], $actor, $forceDeleteOrder),
                'restore:gateways' => $this->restoreGateway($validated['id'], $actor, $restoreGateway),
                'force-delete:gateways' => $this->forceDeleteGateway($validated['id'], $actor, $forceDeleteGateway),
            };
        } catch (ValidationException $exception) {
            $this->dispatch(
                'toast',
                type: 'error',
                title: 'تعذر تنفيذ الإجراء',
                message: $this->validationMessage($exception),
            );

            return;
        } catch (AuthorizationException) {
            abort(403);
        } catch (ModelNotFoundException) {
            abort(404);
        } catch (Throwable $exception) {
            report($exception);

            $this->dispatch(
                'toast',
                type: 'error',
                title: 'تعذر تنفيذ الإجراء',
                message: 'حدث خطأ غير متوقع. حاول مرة أخرى.',
            );

            return;
        }

        unset($this->data);

        if ($message !== null) {
            $this->dispatch(
                'toast',
                type: 'success',
                title: $validated['action'] === 'restore' ? 'تمت الاستعادة' : 'تم الحذف النهائي',
                message: $message,
            );
        }
    }

    /**
     * @return array{
     *     items: LengthAwarePaginator<int, User|Product|Order|PaymentGateway>,
     *     counts: array{users: int, products: int, orders: int, gateways: int}
     * }
     */
    #[Computed]
    public function data(): array
    {
        return app(ListTrashService::class)->handle(
            type: $this->type,
            search: trim($this->search),
            dateFrom: $this->dateFrom !== '' ? $this->dateFrom : null,
            dateTo: $this->dateTo !== '' ? $this->dateTo : null,
            admin: $this->admin(),
        );
    }

    public function render(): View
    {
        return view('livewire.dashboard.trash.index');
    }

    private function restoreUser(string $id, User $actor, RestoreUserService $service): string
    {
        $user = User::onlyTrashed()->whereKey($id)->firstOrFail();
        $this->authorizeForUser($actor, 'restore', $user);
        $service->handle($user);

        return 'تمت استعادة المستخدم بنجاح.';
    }

    private function forceDeleteUser(string $id, User $actor, ForceDeleteUserService $service): string
    {
        $user = User::onlyTrashed()->whereKey($id)->firstOrFail();
        $this->authorizeForUser($actor, 'forceDelete', $user);
        $service->handle($user, $actor);

        return 'تم حذف المستخدم نهائياً.';
    }

    private function restoreProduct(string $id, User $actor, RestoreProductService $service, NotifyProductActivity $notifier): string
    {
        $product = Product::onlyTrashed()->where('created_by', $actor->getKey())->whereKey($id)->firstOrFail();
        $this->authorizeForUser($actor, 'restore', $product);
        $service->handle($product, $actor);
        $product->refresh();
        $notifier->dispatch($product, $actor, 'restored', (string) Str::ulid());

        return 'تمت استعادة المنتج بنجاح.';
    }

    private function forceDeleteProduct(string $id, User $actor, ForceDeleteProductService $service, NotifyProductActivity $notifier): ?string
    {
        $product = Product::onlyTrashed()->where('created_by', $actor->getKey())->whereKey($id)->firstOrFail();
        $this->authorizeForUser($actor, 'forceDelete', $product);
        $imageRemoved = $service->handle($product, $actor);
        $notifier->dispatch($product, $actor, 'permanently_deleted', (string) Str::ulid());

        if (! $imageRemoved) {
            $this->dispatch(
                'toast',
                type: 'warning',
                title: 'تم الحذف مع تنبيه',
                message: 'تم حذف المنتج نهائياً، لكن تعذر حذف ملف صورته.',
            );

            return null;
        }

        return 'تم حذف المنتج نهائياً.';
    }

    private function restoreOrder(string $id, User $actor, RestoreOrderService $service): string
    {
        $order = Order::onlyTrashed()->whereKey($id)->firstOrFail();
        $this->authorizeForUser($actor, 'restore', $order);
        $service->handle($order, $actor);

        return __('orders.restored');
    }

    private function forceDeleteOrder(string $id, User $actor, ForceDeleteOrderService $service): string
    {
        $order = Order::onlyTrashed()->whereKey($id)->firstOrFail();
        $this->authorizeForUser($actor, 'forceDelete', $order);
        $service->handle($order, $actor);

        return __('orders.permanently_deleted');
    }

    private function restoreGateway(string $id, User $actor, RestorePaymentGatewayService $service): string
    {
        $gateway = PaymentGateway::onlyTrashed()->whereKey($id)->firstOrFail();
        $this->authorizeForUser($actor, 'restore', $gateway);
        $service->handle($gateway, $actor);

        return __('payments.gateway_restored');
    }

    private function forceDeleteGateway(string $id, User $actor, ForceDeletePaymentGatewayService $service): string
    {
        $gateway = PaymentGateway::onlyTrashed()->whereKey($id)->firstOrFail();
        $this->authorizeForUser($actor, 'forceDelete', $gateway);
        $service->handle($gateway, $actor);

        return __('payments.gateway_permanently_deleted');
    }

    private function admin(): User
    {
        $user = Auth::guard('admin')->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }

    private function sanitizeDates(): void
    {
        if (! $this->isValidDate($this->dateFrom)) {
            $this->dateFrom = '';
        }

        if (! $this->isValidDate($this->dateTo)) {
            $this->dateTo = '';
        }

        if ($this->dateFrom !== '' && $this->dateTo !== '' && $this->dateTo < $this->dateFrom) {
            $this->dateFrom = '';
            $this->dateTo = '';
        }
    }

    private function isValidDate(string $value): bool
    {
        if ($value === '') {
            return true;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private function validationMessage(ValidationException $exception): string
    {
        return (string) (collect($exception->errors())->flatten()->first() ?? 'تعذر تنفيذ الإجراء.');
    }
}
