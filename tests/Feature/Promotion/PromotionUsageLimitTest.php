<?php

declare(strict_types=1);

namespace Tests\Feature\Promotion;

use App\Enums\Payment\PaymentMethod;
use App\Exceptions\Domain\AccommodationUnavailable;
use App\Exceptions\Domain\PromotionUnavailable;
use App\Models\Promotion;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Promotion\PromotionService;
use App\Services\Reservation\AccommodationPricingService;
use App\Services\Reservation\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\Concerns\BuildsPromotions;
use Tests\TestCase;

/**
 * Many customers, few uses: what each checkout *showed* never matters — the
 * limit is re-checked under lock when the booking is written. (The real
 * multi-process race runs in ConcurrentPromotionTest on MySQL/MariaDB.)
 */
final class PromotionUsageLimitTest extends TestCase
{
    use BuildsCampeFixtures;
    use BuildsPromotions;
    use RefreshDatabase;

    public function test_every_customer_saw_the_code_as_valid_but_only_the_limit_is_redeemed(): void
    {
        $branch = $this->branch();
        $promotion = $this->promotion(['code' => 'FLASH', 'usage_limit' => 3]);
        $service = app(PromotionService::class);
        $period = $this->stay(10, 2);

        // Eight customers open the checkout at the same time: all are shown the discount.
        $shoppers = [];
        for ($i = 0; $i < 8; $i++) {
            $type = $this->accommodationType($branch, price: '500000.00');
            $customer = User::factory()->create();
            $quote = $service->quote($service->contextForStay($type, app(AccommodationPricingService::class)->quote($type, $period), $customer->id), 'FLASH');
            $this->assertNull($quote->codeError);
            $shoppers[] = [$type, $customer];
        }

        $outcomes = [];
        foreach ($shoppers as [$type, $customer]) {
            try {
                app(ReservationService::class)->book($customer, $type, $period, 2, 1, $this->guest(), PaymentMethod::PayAtBranch, (string) Str::uuid(), promotionCode: 'FLASH');
                $outcomes[] = 'redeemed';
            } catch (PromotionUnavailable $e) {
                $this->assertSame('Mã đã hết lượt sử dụng.', $e->getMessage());
                $outcomes[] = 'refused';
            }
        }

        $this->assertSame(['redeemed', 'redeemed', 'redeemed', 'refused', 'refused', 'refused', 'refused', 'refused'], $outcomes);
        $this->assertSame(3, Promotion::query()->findOrFail($promotion->id)->used_count);
        // A refused code rolls the whole booking back: no reservation without its discount.
        $this->assertSame(3, Reservation::query()->count());
    }

    public function test_a_failed_booking_after_the_promotion_lock_does_not_consume_a_use(): void
    {
        $type = $this->accommodationType(units: 1, price: '500000.00');
        $promotion = $this->promotion(['code' => 'FLASH', 'usage_limit' => 5]);
        $this->book($type, $this->stay(10, 2));

        try {
            app(ReservationService::class)->book($this->customer(), $type, $this->stay(10, 2), 2, 1, $this->guest(), PaymentMethod::PayAtBranch, (string) Str::uuid(), promotionCode: 'FLASH');
            $this->fail('The type is full.');
        } catch (AccommodationUnavailable) {
        }

        $this->assertSame(0, $promotion->refresh()->used_count);
    }
}
