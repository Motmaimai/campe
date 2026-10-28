<?php

declare(strict_types=1);

namespace Tests\Feature\Reservation;

use App\Enums\Accommodation\AccommodationUnitStatus;
use App\Models\AccommodationRate;
use App\Services\Reservation\AccommodationPricingService;
use App\Services\Reservation\BranchAvailabilityService;
use App\Services\Reservation\RoomInventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class AvailabilityAndPricingTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    public function test_price_is_base_price_times_nights_times_units(): void
    {
        $type = $this->accommodationType(units: 3, price: '1200000.00');

        $quote = app(AccommodationPricingService::class)->quote($type, $this->stay(5, 3), 2);

        $this->assertSame(3, $quote->nightCount());
        $this->assertSame('7200000.00', $quote->total->toDecimal());
    }

    public function test_seasonal_and_special_date_rates_apply_per_night_by_priority(): void
    {
        $type = $this->accommodationType(price: '1000000.00');
        $period = $this->stay(5, 3);
        [$n1, $n2, $n3] = $period->eachNight();

        AccommodationRate::factory()->for($type)->create([
            'name' => 'Season', 'starts_on' => $n1, 'ends_on' => $n3, 'nightly_price' => '1500000.00', 'priority' => 1,
        ]);
        AccommodationRate::factory()->for($type)->create([
            'name' => 'Holiday', 'starts_on' => $n2, 'ends_on' => $n2, 'nightly_price' => '3000000.00', 'priority' => 20,
        ]);

        $quote = app(AccommodationPricingService::class)->quote($type, $period, 1);

        $this->assertSame(['1500000.00', '3000000.00', '1500000.00'], array_map(fn ($n) => $n['unit_price']->toDecimal(), $quote->nights));
        $this->assertSame('6000000.00', $quote->total->toDecimal());
    }

    public function test_weekday_filtered_rates_only_apply_on_those_weekdays(): void
    {
        $type = $this->accommodationType(price: '1000000.00');
        $period = $this->stay(1, 7);
        $nights = $period->eachNight();

        AccommodationRate::factory()->for($type)->create([
            'name' => 'Weekend', 'starts_on' => $nights[0], 'ends_on' => $nights[6], 'nightly_price' => '1250000.00', 'weekdays' => [5, 6], 'priority' => 5,
        ]);

        $quote = app(AccommodationPricingService::class)->quote($type, $period, 1);

        // A 7-night window contains exactly one Friday and one Saturday.
        $this->assertSame('7500000.00', $quote->total->toDecimal());
    }

    public function test_check_out_day_is_not_occupied(): void
    {
        $type = $this->accommodationType(units: 1);
        $this->book($type, $this->stay(5, 2)); // nights 5 and 6

        $inventory = app(RoomInventoryService::class);

        $this->assertSame(0, $inventory->availableUnits($type, $this->stay(6, 1)));
        $this->assertSame(1, $inventory->availableUnits($type, $this->stay(7, 2)), 'Arriving on the previous guest\'s check-out day must be possible.');
        $this->assertSame(1, $inventory->availableUnits($type, $this->stay(3, 2)), 'Leaving on the next guest\'s check-in day must be possible.');
    }

    public function test_availability_uses_the_peak_night_across_the_stay(): void
    {
        $type = $this->accommodationType(units: 3);
        $this->book($type, $this->stay(5, 1), quantity: 2);
        $this->book($type, $this->stay(6, 1), quantity: 1);

        $this->assertSame(1, app(RoomInventoryService::class)->availableUnits($type, $this->stay(5, 2)));
    }

    public function test_units_out_of_service_are_not_sellable(): void
    {
        $type = $this->accommodationType(units: 2);
        $type->units()->first()->update(['status' => AccommodationUnitStatus::Maintenance]);

        $this->assertSame(1, app(RoomInventoryService::class)->availableUnits($type, $this->stay(5, 1)));
    }

    public function test_search_computes_units_needed_from_guests(): void
    {
        $branch = $this->branch();
        $type = $this->accommodationType($branch, units: 3, price: '500000.00', maxGuests: 2);

        $results = app(BranchAvailabilityService::class)->search($branch, $this->stay(5, 2), guests: 5);
        $result = $results->firstWhere('type.id', $type->id);

        $this->assertSame(3, $result->unitsNeeded);
        $this->assertTrue($result->isBookable());
        $this->assertSame('3000000.00', $result->quote->total->toDecimal());
    }
}
