<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\Promotion\PromotionChannel;
use App\Support\Money;

/**
 * What a promotion is evaluated against. Built by the server from its own
 * prices (never from browser amounts).
 */
final readonly class PromotionContext
{
    /**
     * @param  list<PromotionLine>  $lines
     * @param  ?string  $customerKey  "u:<id>" or "p:<hash>"; null = anonymous (per-customer limited promotions don't apply)
     */
    public function __construct(
        public PromotionChannel $channel,
        public int $branchId,
        public Money $subtotal,
        public array $lines,
        public ?int $userId = null,
        public ?string $customerKey = null,
    ) {}

    public static function customerKeyForUser(int $userId): string
    {
        return 'u:'.$userId;
    }

    /** Phone numbers are stored only as a hash. Null when it has too few digits to identify anyone. */
    public static function customerKeyForPhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (str_starts_with($digits, '84') && strlen($digits) >= 11) {
            $digits = '0'.substr($digits, 2);
        }

        return strlen($digits) >= 9 ? 'p:'.hash('sha256', $digits) : null;
    }
}
