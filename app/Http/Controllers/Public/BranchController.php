<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\Branch\BranchService;
use App\Services\Experience\BranchSceneService;
use App\Services\Menu\MenuService;
use App\Services\Reservation\BookingPolicyService;
use Illuminate\View\View;

final class BranchController extends Controller
{
    public function show(Branch $branch, BranchService $branches, MenuService $menu, BranchSceneService $scenes, BookingPolicyService $policies): View
    {
        abort_unless($branch->status->isPubliclyVisible(), 404);

        return view('public.branches.show', [
            'branch' => $branches->loadForPublicPage($branch),
            'menu' => $menu->menuFor($branch),
            'hasScene' => $scenes->publishedFor($branch) !== null,
            'nearby' => $branches->nearbyInProvince($branch),
            'bookingRules' => $policies->effective($branch)['rules'],
        ]);
    }

    public function experience(Branch $branch, BranchSceneService $scenes): View
    {
        abort_unless($branch->status->isPubliclyVisible(), 404);

        $scene = $scenes->publishedFor($branch);
        abort_if($scene === null, 404);

        $branch->load(['province', 'images', 'openingHours']);

        return view('public.branches.experience', [
            'branch' => $branch,
            'scene' => $scene,
            'sceneConfig' => $scenes->toClientConfig($branch, $scene),
        ]);
    }

    public function accommodation(Branch $branch, string $stay): View
    {
        abort_unless($branch->status->isPubliclyVisible(), 404);

        return view('public.branches.accommodation', [
            'branch' => $branch->load('province'),
            'stay' => $branch->accommodationTypes()->active()->where('slug', $stay)->with('amenities')->firstOrFail(),
        ]);
    }
}
