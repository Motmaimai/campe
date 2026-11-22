<?php

declare(strict_types=1);

namespace App\Services\Branch;

use App\Data\BranchSearchCriteria;
use App\Enums\Accommodation\AccommodationKind;
use App\Enums\Branch\BranchStatus;
use App\Enums\Experience\SceneStatus;
use App\Enums\User\Permission;
use App\Models\Branch;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class BranchService
{
    /** Attributes a Branch Admin may edit on their own branch. */
    private const BRANCH_ADMIN_EDITABLE = [
        'tagline', 'description', 'phone', 'email', 'check_in_time', 'check_out_time',
        'cover_image_path', 'reservation_policy', 'cancellation_policy', 'free_cancellation_hours',
        'seo_title', 'seo_description', 'seo_image_path',
        'accepts_reservations', 'accepts_orders', 'offers_site_delivery',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ProvinceService $provinces,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(User $actor, array $data): Branch
    {
        $this->authorizeGlobal($actor);

        return DB::transaction(function () use ($actor, $data): Branch {
            $branch = new Branch;
            $branch->fill($data);
            $branch->slug = $this->uniqueSlug($data['slug'] ?? $data['name']);
            $branch->status = BranchStatus::Draft;
            $branch->save();

            $this->syncDefaultOpeningHours($branch);
            $this->audit->log('branch.created', $branch, ['name' => $branch->name], $actor);
            $this->provinces->flush();

            return $branch;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(User $actor, Branch $branch, array $data): Branch
    {
        if (! $actor->hasPermission(Permission::BranchesUpdate) || ! $actor->canAccessBranch($branch)) {
            throw new AuthorizationException('You may not edit this branch.');
        }

        // Branch Admins cannot move, rename or re-slug a branch; ignore anything outside their whitelist.
        if (! $actor->hasPermission(Permission::BranchesManage)) {
            $data = array_intersect_key($data, array_flip(self::BRANCH_ADMIN_EDITABLE));
        }

        unset($data['status']);

        $branch->fill($data);

        if (isset($data['slug']) && $branch->isDirty('slug')) {
            $branch->slug = $this->uniqueSlug($data['slug'], $branch->id);
        }

        $changes = array_keys($branch->getDirty());
        $branch->save();

        if ($changes !== []) {
            $this->audit->log('branch.updated', $branch, ['fields' => $changes], $actor);
            $this->provinces->flush();
        }

        return $branch;
    }

    public function changeStatus(User $actor, Branch $branch, BranchStatus $status): Branch
    {
        $this->authorizeGlobal($actor);

        $from = $branch->status;
        $branch->status = $status;
        $branch->save();

        $this->audit->log('branch.status_changed', $branch, ['from' => $from->value, 'to' => $status->value], $actor);
        $this->provinces->flush();

        return $branch;
    }

    /**
     * @param  array<int, array{day_of_week:int, opens_at:?string, closes_at:?string, is_closed:bool}>  $hours
     */
    public function syncOpeningHours(User $actor, Branch $branch, array $hours): void
    {
        if (! $actor->hasPermission(Permission::BranchesUpdate) || ! $actor->canAccessBranch($branch)) {
            throw new AuthorizationException('You may not edit this branch.');
        }

        DB::transaction(function () use ($branch, $hours): void {
            foreach ($hours as $row) {
                $branch->openingHours()->updateOrCreate(
                    ['day_of_week' => (int) $row['day_of_week']],
                    [
                        'is_closed' => (bool) $row['is_closed'],
                        'opens_at' => $row['is_closed'] ? null : $row['opens_at'],
                        'closes_at' => $row['is_closed'] ? null : $row['closes_at'],
                    ],
                );
            }
        });
    }

    /** Public discovery query (only publicly visible branches). */
    public function search(BranchSearchCriteria $criteria, int $perPage = 12): LengthAwarePaginator
    {
        $query = $this->filtered($criteria)
            ->with(['province', 'amenities:id,name', 'scene:id,branch_id,status,environment',
                'accommodationTypes' => fn ($q) => $q->active()->select('id', 'branch_id', 'kind')])
            ->withMin(['accommodationTypes as from_price' => fn (Builder $q) => $q->active()], 'base_price')
            ->withCount(['accommodationTypes as stay_count' => fn (Builder $q) => $q->active()]);

        match ($criteria->sort) {
            // Branches without stays (coffee-only) go last in price sorts.
            BranchSearchCriteria::SORT_PRICE_ASC => $query->orderByRaw('from_price IS NULL')->orderBy('from_price'),
            BranchSearchCriteria::SORT_PRICE_DESC => $query->orderByRaw('from_price IS NULL')->orderByDesc('from_price'),
            BranchSearchCriteria::SORT_NAME => $query->orderBy('name'),
            default => $query->orderByDesc('is_featured')->orderBy('sort_order')->orderBy('name'),
        };

        return $query->orderBy('id')->paginate($perPage);
    }

    /**
     * Option counts for the filter sidebar, within the province/search scope
     * (ignoring the facet selections themselves, like most booking sites).
     *
     * @return array{kinds: array<string, int>, amenities: array<int, int>, prices: array<string, int>, total: int}
     */
    public function facets(BranchSearchCriteria $criteria): array
    {
        $base = fn () => $this->filtered($criteria->baseScope());
        $ids = $base()->pluck('branches.id');

        $kinds = [];
        foreach (AccommodationKind::cases() as $kind) {
            $kinds[$kind->value] = $base()->whereHas('accommodationTypes', fn (Builder $t) => $t->active()->where('kind', $kind))->count();
        }

        $prices = [];
        foreach (BranchSearchCriteria::PRICE_BANDS as $band => $range) {
            $prices[$band] = $this->filtered(new BranchSearchCriteria($criteria->provinceId, $criteria->search, priceBand: $band))->count();
        }

        $amenities = DB::table('amenity_branch')
            ->whereIn('branch_id', $ids)
            ->groupBy('amenity_id')
            ->selectRaw('amenity_id, COUNT(*) as total')
            ->pluck('total', 'amenity_id')
            ->map(fn ($n) => (int) $n)
            ->all();

        return ['kinds' => $kinds, 'amenities' => $amenities, 'prices' => $prices, 'total' => $ids->count()];
    }

    private function filtered(BranchSearchCriteria $criteria): Builder
    {
        return Branch::query()
            ->publiclyVisible()
            ->when($criteria->provinceId, fn (Builder $q, int $id) => $q->where('province_id', $id))
            ->when($criteria->search, function (Builder $q, string $term): void {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $q->where(fn (Builder $q) => $q->where('name', 'like', $like)
                    ->orWhere('address', 'like', $like)
                    ->orWhere('tagline', 'like', $like)
                    ->orWhereHas('province', fn (Builder $p) => $p->where('name', 'like', $like)));
            })
            ->when($criteria->amenityIds !== [], function (Builder $q) use ($criteria): void {
                foreach ($criteria->amenityIds as $amenityId) {
                    $q->whereHas('amenities', fn (Builder $a) => $a->whereKey($amenityId));
                }
            })
            // Several stay types = "any of them".
            ->when($criteria->kinds !== [], fn (Builder $q) => $q->whereHas(
                'accommodationTypes',
                fn (Builder $t) => $t->active()->whereIn('kind', $criteria->kinds),
            ))
            ->when($criteria->priceBand !== null && isset(BranchSearchCriteria::PRICE_BANDS[$criteria->priceBand]), function (Builder $q) use ($criteria): void {
                [$min, $max] = BranchSearchCriteria::PRICE_BANDS[$criteria->priceBand];
                $q->whereHas('accommodationTypes', fn (Builder $t) => $t->active()
                    ->when($min !== null, fn (Builder $t) => $t->where('base_price', '>=', $min))
                    ->when($max !== null, fn (Builder $t) => $t->where('base_price', '<', $max)));
            });
    }

    /** @return Collection<int, Branch> */
    public function featured(int $limit = 4): Collection
    {
        return Branch::query()
            ->publiclyVisible()
            ->with(['province', 'scene:id,branch_id,status,environment', 'amenities:id,name'])
            ->withMin(['accommodationTypes as from_price' => fn (Builder $q) => $q->active()], 'base_price')
            ->withCount(['accommodationTypes as stay_count' => fn (Builder $q) => $q->active()])
            ->orderByDesc('is_featured')
            ->orderBy('sort_order')
            ->limit($limit)
            ->get();
    }

    /**
     * Options for the destination dropdown: provinces with public branches, then the branches.
     * Values are "p:{province-slug}" or "b:{branch-slug}" (resolved by SearchController).
     *
     * @return list<array{value: string, label: string, group: string, hint: string}>
     */
    public function destinationOptions(): array
    {
        $provinces = $this->provinces->withBranches();
        $branches = Branch::query()->publiclyVisible()->with('province:id,name')->orderBy('name')->get(['id', 'name', 'slug', 'province_id']);

        $options = [];
        foreach ($provinces as $province) {
            $options[] = [
                'value' => 'p:'.$province->slug,
                'label' => $province->name,
                'group' => __('Tỉnh / thành phố'),
                'hint' => trans_choice(':count điểm đến', $province->public_branches_count, ['count' => $province->public_branches_count]),
            ];
        }

        foreach ($branches as $branch) {
            $options[] = ['value' => 'b:'.$branch->slug, 'label' => $branch->name, 'group' => __('Điểm đến Campe'), 'hint' => $branch->province->name];
        }

        return $options;
    }

    /** Loads everything the public branch page renders, in a fixed number of queries. */
    public function loadForPublicPage(Branch $branch): Branch
    {
        return $branch->load([
            'province',
            'openingHours',
            'amenities',
            'images',
            'accommodationTypes' => fn ($q) => $q->active()->withCount('sellableUnits')->with('amenities'),
            'scene' => fn ($q) => $q->where('status', SceneStatus::Published),
            'publishedReviews' => fn ($q) => $q->with('user:id,name')->limit(6),
        ])->loadCount('publishedReviews')->loadAvg('publishedReviews', 'rating');
    }

    /** @return Collection<int, Branch> */
    public function nearbyInProvince(Branch $branch, int $limit = 3): Collection
    {
        return Branch::query()
            ->publiclyVisible()
            ->where('province_id', $branch->province_id)
            ->whereKeyNot($branch->id)
            ->with(['province', 'scene:id,branch_id,status,environment'])
            ->limit($limit)
            ->get();
    }

    private function syncDefaultOpeningHours(Branch $branch): void
    {
        for ($day = 0; $day <= 6; $day++) {
            $branch->openingHours()->create([
                'day_of_week' => $day,
                'opens_at' => '07:00:00',
                'closes_at' => '22:00:00',
                'is_closed' => false,
            ]);
        }
    }

    private function uniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'branch';
        $slug = $base;
        $i = 2;

        while (Branch::query()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }

    private function authorizeGlobal(User $actor): void
    {
        if (! $actor->hasPermission(Permission::BranchesManage)) {
            throw new AuthorizationException('Only Super Admins can manage branches.');
        }
    }
}
