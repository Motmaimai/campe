<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\Promotion\DiscountType;
use App\Enums\Promotion\PromotionChannel;
use App\Models\Promotion;

trait BuildsPromotions
{
    /** A promotion row for tests (defaults: 10% code "SAVE10", all channels, platform-wide, no limits). */
    protected function promotion(array $attributes = []): Promotion
    {
        $promotion = new Promotion;
        $promotion->forceFill(array_merge([
            'branch_id' => null,
            'name' => 'Ưu đãi thử nghiệm',
            'code' => 'SAVE10',
            'discount_type' => DiscountType::Percent,
            'discount_value' => '10.00',
            'channels' => array_map(fn (PromotionChannel $c) => $c->value, PromotionChannel::cases()),
            'is_active' => true,
            'is_stackable' => false,
            'priority' => 0,
            'used_count' => 0,
        ], $attributes))->save();

        return $promotion->refresh();
    }
}
