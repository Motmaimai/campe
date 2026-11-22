<?php

declare(strict_types=1);

namespace App\Services\Order;

use App\Data\CartLine;
use App\Exceptions\Domain\InvalidOrder;
use App\Models\Branch;
use Illuminate\Contracts\Session\Session;

/**
 * Session cart, one per branch. Stores identifiers and quantities only —
 * never prices. Prices are always computed by OrderPricingService.
 */
final class CartService
{
    private ?int $qrLocationId = null;

    public function __construct(private readonly Session $session) {}

    public function forLocation(?int $id): self
    {
        $cart = clone $this;
        $cart->qrLocationId = $id;

        return $cart;
    }

    /** @return list<CartLine> */
    public function lines(Branch $branch): array
    {
        return array_values(array_map(
            fn (array $row): CartLine => CartLine::fromArray($row),
            $this->session->get($this->key($branch), []),
        ));
    }

    /** @param list<int> $optionIds */
    public function add(Branch $branch, int $productId, int $variantId, array $optionIds, int $quantity, ?string $note): CartLine
    {
        $optionIds = array_values(array_unique(array_map('intval', $optionIds)));
        sort($optionIds);
        $note = $note !== null ? (trim($note) ?: null) : null;

        $id = substr(hash('sha256', implode('|', [$productId, $variantId, implode(',', $optionIds), (string) $note])), 0, 16);
        $rows = $this->session->get($this->key($branch), []);

        if (! isset($rows[$id]) && count($rows) >= (int) config('campe.orders.max_lines')) {
            throw new InvalidOrder('Your cart is full.');
        }

        $existingQty = (int) ($rows[$id]['quantity'] ?? 0);
        $line = new CartLine($id, $productId, $variantId, $optionIds, $this->clampQuantity($existingQty + $quantity), $note);

        $rows[$id] = $line->toArray();
        $this->session->put($this->key($branch), $rows);

        return $line;
    }

    public function updateQuantity(Branch $branch, string $lineId, int $quantity): void
    {
        $rows = $this->session->get($this->key($branch), []);

        if (! isset($rows[$lineId])) {
            return;
        }

        if ($quantity <= 0) {
            unset($rows[$lineId]);
        } else {
            $rows[$lineId]['quantity'] = $this->clampQuantity($quantity);
        }

        $this->session->put($this->key($branch), $rows);
    }

    public function remove(Branch $branch, string $lineId): void
    {
        $this->updateQuantity($branch, $lineId, 0);
    }

    public function clear(Branch $branch): void
    {
        $this->session->forget($this->key($branch));
    }

    private function clampQuantity(int $quantity): int
    {
        return max(1, min($quantity, (int) config('campe.orders.max_line_quantity')));
    }

    private function key(Branch $branch): string
    {
        return $this->qrLocationId === null
            ? "cart.branch_{$branch->id}"
            : "cart.qr_branch_{$branch->id}_location_{$this->qrLocationId}";
    }
}
