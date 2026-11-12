<?php

declare(strict_types=1);

namespace App\Services\Branch;

use App\Enums\Accommodation\AccommodationKind;
use App\Enums\Accommodation\AccommodationStatus;
use App\Enums\Branch\BranchStatus;
use App\Enums\Review\ReviewStatus;
use App\Models\AccommodationType;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Read-only homepage highlights, drawn from live data of publicly visible branches. */
final class HighlightService
{
    /** @return Collection<int, AccommodationType> one representative type per kind, cheapest first */
    public function stays(int $limit = 8): Collection
    {
        return AccommodationType::query()
            ->where('status', AccommodationStatus::Active)
            ->whereHas('branch', fn (Builder $q) => $q->where('status', BranchStatus::Active))
            ->whereHas('sellableUnits')
            ->with(['branch:id,name,slug,province_id', 'branch.province:id,name', 'amenities:id,name'])
            ->orderBy('sort_order')
            ->orderBy('base_price')
            ->limit($limit)
            ->get();
    }

    /**
     * Stay types that are actually bookable somewhere, with how many listings each has.
     *
     * @return list<array{kind: AccommodationKind, count: int}>
     */
    public function stayKinds(): array
    {
        $counts = AccommodationType::query()
            ->where('status', AccommodationStatus::Active)
            ->whereHas('branch', fn (Builder $q) => $q->where('status', BranchStatus::Active))
            ->whereHas('sellableUnits')
            ->selectRaw('kind, COUNT(*) as total')
            ->groupBy('kind')
            ->pluck('total', 'kind');

        $kinds = [];
        foreach (AccommodationKind::cases() as $kind) {
            if (($counts[$kind->value] ?? 0) > 0) {
                $kinds[] = ['kind' => $kind, 'count' => (int) $counts[$kind->value]];
            }
        }

        return $kinds;
    }

    /** @return Collection<int, Product> shared catalog drinks that at least one branch currently offers */
    public function signatureDrinks(int $limit = 6): Collection
    {
        return Product::query()
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->whereHas('menuItems', fn (Builder $q) => $q->where('is_available', true)
                ->whereHas('branch', fn (Builder $b) => $b->where('status', BranchStatus::Active)))
            ->with(['category:id,name', 'variants' => fn ($q) => $q->where('is_active', true)->orderBy('price')])
            ->orderBy('sort_order')
            ->limit($limit)
            ->get();
    }

    /** @return Collection<int, Review> */
    public function latestReviews(int $limit = 3): Collection
    {
        return Review::query()
            ->where('status', ReviewStatus::Published)
            ->whereHas('branch', fn (Builder $q) => $q->whereIn('status', BranchStatus::publicCases()))
            ->with(['user:id,name', 'branch:id,name,slug'])
            ->latest('published_at')
            ->limit($limit)
            ->get();
    }
}
