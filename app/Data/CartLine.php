<?php

declare(strict_types=1);

namespace App\Data;

/** Raw cart entry as stored in the session. Contains no prices by design. */
final readonly class CartLine
{
    /** @param list<int> $optionIds */
    public function __construct(
        public string $id,
        public int $productId,
        public int $variantId,
        public array $optionIds,
        public int $quantity,
        public ?string $note = null,
    ) {}

    /** @param array{id:string, product_id:int, variant_id:int, option_ids:list<int>, quantity:int, note:?string} $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['id'],
            (int) $data['product_id'],
            (int) $data['variant_id'],
            array_values(array_map('intval', $data['option_ids'] ?? [])),
            (int) $data['quantity'],
            $data['note'] ?? null,
        );
    }

    /** @return array{id:string, product_id:int, variant_id:int, option_ids:list<int>, quantity:int, note:?string} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->productId,
            'variant_id' => $this->variantId,
            'option_ids' => $this->optionIds,
            'quantity' => $this->quantity,
            'note' => $this->note,
        ];
    }
}
