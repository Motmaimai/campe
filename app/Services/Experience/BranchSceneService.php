<?php

declare(strict_types=1);

namespace App\Services\Experience;

use App\Enums\Accommodation\AccommodationStatus;
use App\Enums\Experience\SceneStatus;
use App\Enums\User\Permission;
use App\Models\Branch;
use App\Models\BranchScene;
use App\Models\SceneHotspot;
use App\Models\User;
use App\Support\BranchScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

final class BranchSceneService
{
    /** @param array<string, mixed> $data */
    public function create(User $actor, array $data): BranchScene
    {
        if (! $actor->hasPermission(Permission::ScenesManage)) {
            throw new AuthorizationException('You may not manage 3D scenes.');
        }

        $branch = BranchScope::resolve($actor, $data['branch_id'] ?? null);
        unset($data['branch_id']);

        $scene = new BranchScene;
        $scene->fill($data);
        $scene->branch_id = $branch->id;
        $scene->save();

        return $scene;
    }

    public function publishedFor(Branch $branch): ?BranchScene
    {
        return $branch->scene()
            ->where('status', SceneStatus::Published)
            ->with(['hotspots.accommodationType' => fn ($q) => $q->withCount('sellableUnits')])
            ->first();
    }

    /**
     * Public, serializable scene description consumed by resources/js/experience.
     * Contains only public data (no storage paths beyond public URLs, no ids of private records).
     *
     * @return array<string, mixed>
     */
    public function toClientConfig(Branch $branch, BranchScene $scene): array
    {
        return [
            'branch' => ['name' => $branch->name, 'slug' => $branch->slug],
            'isDemonstration' => $scene->is_demonstration,
            'environment' => $scene->environment->value,
            'modelUrl' => $scene->model_path && Storage::disk('public')->exists($scene->model_path) ? $scene->modelUrl() : null,
            'modelAttribution' => $scene->model_attribution,
            'camera' => ['x' => $scene->camera_x, 'y' => $scene->camera_y, 'z' => $scene->camera_z],
            'hotspots' => $scene->hotspots->map(fn (SceneHotspot $h): array => [
                'id' => 'h'.$h->id,
                'kind' => $h->kind->value,
                'kindLabel' => $h->kind->getLabel(),
                'label' => $h->label,
                'description' => $h->description,
                'position' => [$h->position_x, $h->position_y, $h->position_z],
                'accommodation' => $h->accommodationType && $h->accommodationType->status === AccommodationStatus::Active ? [
                    'name' => $h->accommodationType->name,
                    'kind' => $h->accommodationType->kind->getLabel(),
                    'maxGuests' => $h->accommodationType->max_guests,
                    'fromPrice' => format_money($h->accommodationType->base_price),
                    'units' => $h->accommodationType->sellable_units_count,
                    'url' => URL::route('branches.rooms', ['branch' => $branch->slug]).'#stay-'.$h->accommodationType->slug,
                ] : null,
            ])->values()->all(),
        ];
    }
}
