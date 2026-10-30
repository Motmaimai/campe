<?php

declare(strict_types=1);

namespace App\Services\Branch;

use App\Models\Province;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

final class ProvinceService
{
    public const CACHE_KEY = 'campe.provinces.with_public_branch_counts';

    /**
     * All provinces with their count of publicly visible branches. Public,
     * user-agnostic data — safe to cache; BranchService invalidates it.
     *
     * @return Collection<int, Province>
     */
    public function withPublicBranchCounts(): Collection
    {
        // Cache plain attribute arrays (the cache store does not unserialize objects), then hydrate.
        $rows = Cache::remember(self::CACHE_KEY, now()->addHour(), fn (): array => Province::query()
            ->withCount('publicBranches')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Province $province): array => $province->getAttributes())
            ->all());

        return Province::hydrate($rows);
    }

    /** @return Collection<int, Province> */
    public function withBranches(): Collection
    {
        return $this->withPublicBranchCounts()->filter(fn (Province $p): bool => $p->public_branches_count > 0)->values();
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
