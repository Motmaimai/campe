<?php

declare(strict_types=1);

namespace App\Services\Accommodation;

use App\Enums\User\Permission;
use App\Models\AccommodationType;
use App\Models\User;
use App\Support\BranchScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Admin-side management of accommodation types (inventory units/rates are child records). */
final class AccommodationService
{
    /** @param array<string, mixed> $data */
    public function create(User $actor, array $data): AccommodationType
    {
        $this->authorize($actor);
        $branch = BranchScope::resolve($actor, $data['branch_id'] ?? null);
        $amenities = $data['amenities'] ?? [];
        unset($data['amenities']);

        return DB::transaction(function () use ($data, $branch, $amenities): AccommodationType {
            $type = new AccommodationType;
            $type->fill($data);
            $type->branch_id = $branch->id;
            $type->slug = $this->uniqueSlug($branch->id, (string) ($data['slug'] ?? $data['name']));
            $type->save();
            $type->amenities()->sync($amenities);

            return $type;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(User $actor, AccommodationType $type, array $data): AccommodationType
    {
        $this->authorize($actor);

        if (! $actor->canAccessBranch($type->branch_id)) {
            throw new AuthorizationException('You may not edit this accommodation.');
        }

        // An accommodation type never moves between branches (its reservations would follow it).
        unset($data['branch_id']);
        $amenities = $data['amenities'] ?? null;
        unset($data['amenities']);

        return DB::transaction(function () use ($type, $data, $amenities): AccommodationType {
            $type->fill($data);

            if ($type->isDirty('slug')) {
                $type->slug = $this->uniqueSlug($type->branch_id, $type->slug, $type->id);
            }

            $type->save();

            if ($amenities !== null) {
                $type->amenities()->sync($amenities);
            }

            return $type;
        });
    }

    private function authorize(User $actor): void
    {
        if (! $actor->hasPermission(Permission::AccommodationManage)) {
            throw new AuthorizationException('You may not manage accommodation.');
        }
    }

    private function uniqueSlug(int $branchId, string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'stay';
        $slug = $base;
        $i = 2;

        while (AccommodationType::query()->where('branch_id', $branchId)->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }
}
