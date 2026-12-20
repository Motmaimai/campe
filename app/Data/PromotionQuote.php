<?php

declare(strict_types=1);

namespace App\Data;

use App\Support\Money;

/** Server-computed promotion outcome for one checkout. */
final readonly class PromotionQuote
{
    /**
     * @param  list<AppliedPromotion>  $applied
     * @param  ?string  $codeError  customer-facing reason the typed code was not applied
     */
    public function __construct(
        public array $applied,
        public Money $discount,
        public ?string $code = null,
        public ?string $codeError = null,
    ) {}

    public static function none(string $currency, ?string $code = null, ?string $codeError = null): self
    {
        return new self([], Money::zero($currency), $code, $codeError);
    }

    public function codeApplied(): bool
    {
        return $this->code !== null && $this->codeError === null;
    }

    /** @return list<int> */
    public function promotionIds(): array
    {
        return array_map(fn (AppliedPromotion $a): int => $a->promotion->id, $this->applied);
    }
}
