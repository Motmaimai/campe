<?php

declare(strict_types=1);

namespace App\Services\Content;

use App\Data\HomepageConfig;
use App\Data\ResolvedHomepage;
use App\Enums\Content\HomepageLayout;
use App\Enums\Content\HomepageMode;
use App\Models\Branch;
use App\Models\Product;
use App\Services\Branch\BranchService;
use App\Services\Menu\MenuService;
use App\Services\Reservation\BookingPolicyService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Decides which homepage to show (the "mode resolver") and loads the data
 * for the single-branch layout. Only publicly visible branches count
 * (Branch::publiclyVisible). Prices and availability are never computed or
 * cached here: the embedded StaySearch uses the booking services.
 */
final class HomepageService
{
    private const BRANCHES_KEY = 'homepage-visible-branches:v1';

    public function __construct(
        private readonly HomepageSettingsService $settings,
        private readonly BranchService $branches,
        private readonly MenuService $menus,
        private readonly BookingPolicyService $bookingPolicies,
    ) {}

    public function resolve(): ResolvedHomepage
    {
        $config = $this->settings->current();
        $visible = $this->visibleBranchIds();

        if ($visible === []) {
            return new ResolvedHomepage(HomepageLayout::Empty, $config, fellBack: $config->mode === HomepageMode::Single);
        }

        if ($config->mode === HomepageMode::Single) {
            if ($config->featuredBranchId !== null && in_array($config->featuredBranchId, $visible, true)) {
                return $this->single($config, $config->featuredBranchId);
            }

            // Featured branch disabled or deleted: behave like Auto instead of failing.
            $fallback = $this->auto($config, $visible);

            return new ResolvedHomepage($fallback->layout, $config, $fallback->branch, fellBack: true);
        }

        if ($config->mode === HomepageMode::Multi) {
            return new ResolvedHomepage(HomepageLayout::Multi, $config);
        }

        return $this->auto($config, $visible);
    }

    /**
     * Public branch ids, featured first. Cached; flushed when any branch is
     * saved or deleted (AppServiceProvider).
     *
     * @return list<int>
     */
    public function visibleBranchIds(): array
    {
        return Cache::remember(self::BRANCHES_KEY, now()->addHour(), fn (): array => Branch::query()
            ->publiclyVisible()
            ->orderByDesc('is_featured')->orderBy('sort_order')->orderBy('id')
            ->pluck('id')->map(fn ($id): int => (int) $id)->all());
    }

    public static function flushBranches(): void
    {
        Cache::forget(self::BRANCHES_KEY);
    }

    /**
     * Everything the single-branch homepage renders, in a fixed number of queries.
     *
     * @return array<string, mixed>
     */
    public function singleBranchData(Branch $branch, HomepageConfig $config): array
    {
        $branch = $this->branches->loadForPublicPage($branch);
        $stays = $branch->accommodationTypes;

        if ($config->featuredTypeIds !== []) {
            $chosen = $stays->whereIn('id', $config->featuredTypeIds);
            $stays = $chosen->isNotEmpty() ? $chosen->values() : $stays;
        }

        $amenities = $config->featuredAmenityIds !== []
            ? $branch->amenities->whereIn('id', $config->featuredAmenityIds)->values()
            : $branch->amenities;

        $menu = $this->menus->menuFor($branch);

        return [
            'branch' => $branch,
            'bookingRules' => $this->bookingPolicies->effective($branch)['rules'],
            'stays' => $stays,
            'amenities' => $amenities->isNotEmpty() ? $amenities : $branch->amenities,
            'menu' => $menu,
            'drinks' => $this->highlightDrinks($menu),
            'heroImage' => $config->heroImageUrl() ?? $branch->coverUrl() ?? $branch->images->first()?->url(),
        ];
    }

    /** @param list<int> $visible */
    private function auto(HomepageConfig $config, array $visible): ResolvedHomepage
    {
        return count($visible) === 1
            ? $this->single($config, $visible[0])
            : new ResolvedHomepage(HomepageLayout::Multi, $config);
    }

    private function single(HomepageConfig $config, int $branchId): ResolvedHomepage
    {
        $branch = Branch::query()->publiclyVisible()->find($branchId);

        if ($branch === null) { // stale cache: the branch changed since
            self::flushBranches();

            return new ResolvedHomepage(HomepageLayout::Multi, $config, fellBack: true);
        }

        return new ResolvedHomepage(HomepageLayout::Single, $config, $branch);
    }

    /**
     * Up to six available drinks for the coffee section: one per category first.
     *
     * @param  Collection<int, array{category: mixed, items: Collection}>  $menu
     * @return Collection<int, Product>
     */
    private function highlightDrinks(Collection $menu): Collection
    {
        $items = $menu->flatMap(fn (array $g) => $g['items'])->filter(fn ($item) => $item->is_available);
        $firstPerCategory = $menu->map(fn (array $g) => $g['items']->firstWhere('is_available', true))->filter();

        return $firstPerCategory->merge($items)->unique('id')->take(6)->map(fn ($item) => $item->product)->values();
    }
}
