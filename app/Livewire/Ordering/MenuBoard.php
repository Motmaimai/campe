<?php

declare(strict_types=1);

namespace App\Livewire\Ordering;

use App\Data\CartLine;
use App\Enums\Menu\ModifierSelection;
use App\Exceptions\Domain\DomainException;
use App\Models\Branch;
use App\Models\Product;
use App\Services\Inventory\FoodInventory;
use App\Services\Menu\MenuService;
use App\Services\Order\CartService;
use App\Services\Order\OrderPricingService;
use App\Services\Order\QrOrderingService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Branch menu with a configurable item dialog and a session cart.
 * The cart stores ids only; every price shown is computed by OrderPricingService.
 */
final class MenuBoard extends Component
{
    #[Locked]
    public int $branchId;

    #[Locked]
    public ?string $qrToken = null;

    #[Locked]
    public ?int $qrLocationId = null;

    public ?int $configuringProductId = null;

    public ?int $variantId = null;

    /** @var array<int|string, mixed> group id => option id (single) or list of option ids (multiple) */
    public array $selections = [];

    public int $quantity = 1;

    public string $note = '';

    public ?string $addError = null;

    public function mount(Branch $branch, ?string $qrToken = null): void
    {
        $this->branchId = $branch->id;
        if ($qrToken !== null) {
            $location = app(QrOrderingService::class)->resolve($qrToken);
            abort_unless($location->branch_id === $branch->id, 404);
            $this->qrToken = $qrToken;
            $this->qrLocationId = $location->id;
        }
    }

    public function configure(int $productId): void
    {
        $product = $this->menuProduct($productId);

        if ($product === null) {
            return;
        }

        $this->configuringProductId = $product->id;
        $this->variantId = ($product->variants->firstWhere('is_default', true) ?? $product->variants->first())?->id;
        $this->selections = [];
        foreach ($product->modifierGroups as $group) {
            $this->selections[$group->id] = $group->selection === ModifierSelection::Multiple ? [] : ($group->is_required ? $group->options->first()?->id : null);
        }
        $this->quantity = 1;
        $this->note = '';
        $this->addError = null;
    }

    public function closeConfigurator(): void
    {
        $this->configuringProductId = null;
    }

    public function add(CartService $cart, OrderPricingService $pricing): void
    {
        $cart = $cart->forLocation($this->qrLocationId);
        $this->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:'.config('campe.orders.max_line_quantity')],
            'note' => ['nullable', 'string', 'max:200'],
            'variantId' => ['required', 'integer'],
        ]);

        $branch = $this->branch();
        $optionIds = collect($this->selections)->flatten()->filter()->map(fn ($id) => (int) $id)->values()->all();
        $candidate = new CartLine('preview', (int) $this->configuringProductId, (int) $this->variantId, $optionIds, $this->quantity, $this->note ?: null);

        // Validate against live menu data before it reaches the cart.
        $priced = $pricing->price($branch, [$candidate]);

        if ($priced->hasProblems()) {
            $this->addError = $priced->problems['preview'];

            return;
        }

        try {
            $cart->add($branch, $candidate->productId, $candidate->variantId, $optionIds, $this->quantity, $candidate->note);
        } catch (DomainException $e) {
            $this->addError = $e->getMessage();

            return;
        }

        $this->configuringProductId = null;
        $this->dispatch('cart-updated');
    }

    public function increment(string $lineId, CartService $cart): void
    {
        $cart = $cart->forLocation($this->qrLocationId);
        $line = collect($cart->lines($this->branch()))->firstWhere('id', $lineId);
        if ($line) {
            $cart->updateQuantity($this->branch(), $lineId, $line->quantity + 1);
        }
    }

    public function decrement(string $lineId, CartService $cart): void
    {
        $cart = $cart->forLocation($this->qrLocationId);
        $line = collect($cart->lines($this->branch()))->firstWhere('id', $lineId);
        if ($line) {
            $cart->updateQuantity($this->branch(), $lineId, $line->quantity - 1);
        }
    }

    public function remove(string $lineId, CartService $cart): void
    {
        $cart->forLocation($this->qrLocationId)->remove($this->branch(), $lineId);
    }

    public function render(MenuService $menu, CartService $cart, OrderPricingService $pricing): View
    {
        $branch = $this->branch();
        $menuGroups = $menu->menuFor($branch);
        $priced = $pricing->price($branch, $cart->forLocation($this->qrLocationId)->lines($branch));

        $configuring = $this->configuringProductId ? $this->menuProduct($this->configuringProductId) : null;
        $preview = null;

        if ($configuring && $this->variantId) {
            $optionIds = collect($this->selections)->flatten()->filter()->map(fn ($id) => (int) $id)->values()->all();
            $preview = $pricing->price($branch, [new CartLine('preview', $configuring->id, (int) $this->variantId, $optionIds, max(1, min($this->quantity, 20)))]);
        }

        return view('livewire.ordering.menu-board', [
            'branch' => $branch,
            'menuGroups' => $menuGroups,
            'cart' => $priced,
            'configuring' => $configuring,
            'preview' => $preview,
            'checkoutUrl' => $this->qrToken === null ? route('checkout.order', $branch) : route('qr.checkout', $this->qrToken),
        ]);
    }

    private function branch(): Branch
    {
        return Branch::query()->findOrFail($this->branchId);
    }

    /** Only products on this branch's menu can be configured. */
    private function menuProduct(int $productId): ?Product
    {
        $product = Product::query()
            ->whereKey($productId)
            ->where('is_active', true)
            ->whereHas('menuItems', fn ($q) => $q->where('branch_id', $this->branchId)->where('is_available', true))
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $this->branchId))
            ->with(['variants' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order'), 'modifierGroups.options' => fn ($q) => $q->where('is_active', true)])
            ->first();
        if ($product === null) {
            return null;
        }

        $availability = app(FoodInventory::class)->availability($this->branchId, $product->variants->modelKeys());
        $variants = $product->variants->filter(fn ($variant) => $availability[$variant->id] ?? true)->values();
        if ($variants->isEmpty()) {
            return null;
        }

        return $product->setRelation('variants', $variants);
    }
}
