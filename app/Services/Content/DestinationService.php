<?php

declare(strict_types=1);

namespace App\Services\Content;

use App\Enums\Content\DestinationMode;
use App\Models\Branch;
use App\Services\Menu\MenuService;

final class DestinationService
{
    public function __construct(
        private readonly DestinationSettingsService $settings,
        private readonly MenuService $menus,
    ) {}

    /** @return array<string, mixed> */
    public function singleData(Branch $branch): array
    {
        $branch->load([
            'images',
            'accommodationTypes' => fn ($query) => $query->active()->with('amenities'),
        ]);

        return [
            'branch' => $branch,
            'cover' => $branch->coverUrl() ?? $branch->images->first()?->url(),
            'stays' => $branch->accommodationTypes,
            'bookable' => $branch->isBookable() && $branch->accommodationTypes->isNotEmpty(),
            'menu' => $this->menus->menuFor($branch),
        ];
    }

    /** @return array{mode: DestinationMode, branch: ?Branch} */
    public function resolve(bool $hasExplorerFilters): array
    {
        $settings = $this->settings->current();

        if ($settings->mode === DestinationMode::Empty) {
            return ['mode' => DestinationMode::Empty, 'branch' => null];
        }

        $public = Branch::query()->publiclyVisible();

        if ($settings->mode === DestinationMode::Single && $settings->featured_branch_id !== null) {
            $branch = (clone $public)->with('province')->find($settings->featured_branch_id);

            if ($branch !== null) {
                return ['mode' => DestinationMode::Single, 'branch' => $branch];
            }
        }

        $branches = $public->limit(2)->get();

        if ($branches->isEmpty()) {
            return ['mode' => DestinationMode::Empty, 'branch' => null];
        }

        if ($settings->mode !== DestinationMode::Multi && ! $hasExplorerFilters && $branches->count() === 1) {
            return ['mode' => DestinationMode::Single, 'branch' => $branches->first()->load('province')];
        }

        return ['mode' => DestinationMode::Multi, 'branch' => null];
    }
}
