<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Data\GuestDetails;
use App\Data\StayPeriod;
use App\Enums\Menu\ModifierSelection;
use App\Enums\Payment\PaymentMethod;
use App\Models\AccommodationType;
use App\Models\Branch;
use App\Models\BranchMenuItem;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Reservation\ReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

trait BuildsCampeFixtures
{
    protected function branch(array $attributes = []): Branch
    {
        return Branch::factory()->create($attributes);
    }

    protected function accommodationType(?Branch $branch = null, int $units = 1, string $price = '1000000.00', int $maxGuests = 2): AccommodationType
    {
        return AccommodationType::factory()
            ->withUnits($units)
            ->create(['branch_id' => ($branch ?? $this->branch())->id, 'base_price' => $price, 'max_guests' => $maxGuests]);
    }

    protected function customer(): User
    {
        return User::factory()->create();
    }

    /** Stay starting $daysFromNow days ahead (branch timezone), lasting $nights. */
    protected function stay(int $daysFromNow, int $nights): StayPeriod
    {
        $today = CarbonImmutable::now('Asia/Ho_Chi_Minh')->startOfDay();

        return StayPeriod::fromDates($today->addDays($daysFromNow), $today->addDays($daysFromNow + $nights), $today);
    }

    protected function guest(): GuestDetails
    {
        return new GuestDetails('Lan Nguyen', 'lan@example.com', '0912345678');
    }

    protected function book(
        AccommodationType $type,
        StayPeriod $period,
        ?User $customer = null,
        PaymentMethod $method = PaymentMethod::PayAtBranch,
        int $guests = 2,
        int $quantity = 1,
        ?string $key = null,
    ): Reservation {
        return app(ReservationService::class)->book(
            $customer ?? $this->customer(),
            $type,
            $period,
            $guests,
            $quantity,
            $this->guest(),
            $method,
            $key ?? (string) Str::uuid(),
        );
    }

    /**
     * A product on a branch menu: variants Small 40k / Large 50k, a required
     * single "Temperature" group and an optional multi "Extras" group (shot +10k, oat +12k).
     *
     * @return array{product: Product, small: int, large: int, iced: int, hot: int, shot: int, oat: int}
     */
    protected function menuProduct(Branch $branch): array
    {
        $product = Product::factory()->withVariants(['Small' => '40000.00', 'Large' => '50000.00'])->create();

        $temperature = ModifierGroup::query()->create(['product_id' => $product->id, 'name' => 'Temperature', 'selection' => ModifierSelection::Single, 'is_required' => true]);
        $iced = ModifierOption::query()->create(['modifier_group_id' => $temperature->id, 'name' => 'Iced', 'price_delta' => '0']);
        $hot = ModifierOption::query()->create(['modifier_group_id' => $temperature->id, 'name' => 'Hot', 'price_delta' => '0']);

        $extras = ModifierGroup::query()->create(['product_id' => $product->id, 'name' => 'Extras', 'selection' => ModifierSelection::Multiple, 'is_required' => false, 'max_selections' => 2]);
        $shot = ModifierOption::query()->create(['modifier_group_id' => $extras->id, 'name' => 'Extra shot', 'price_delta' => '10000.00']);
        $oat = ModifierOption::query()->create(['modifier_group_id' => $extras->id, 'name' => 'Oat milk', 'price_delta' => '12000.00']);

        $item = new BranchMenuItem;
        $item->forceFill(['branch_id' => $branch->id, 'product_id' => $product->id, 'is_available' => true])->save();

        $variants = $product->variants()->get()->keyBy('name');

        return [
            'product' => $product,
            'small' => $variants['Small']->id,
            'large' => $variants['Large']->id,
            'iced' => $iced->id,
            'hot' => $hot->id,
            'shot' => $shot->id,
            'oat' => $oat->id,
        ];
    }
}
