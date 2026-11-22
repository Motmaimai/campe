<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Enums\Content\DestinationMode;
use App\Http\Controllers\Controller;
use App\Models\Province;
use App\Services\Content\DestinationService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

final class DestinationController extends Controller
{
    public function index(Request $request, DestinationService $destinations): View
    {
        $query = $request->query();
        $hasExplorerFilters = array_intersect_key($query, array_flip(['province', 'q', 'amenities', 'price', 'sort', 'view', 'page'])) !== []
            || is_array($query['stay'] ?? null);
        ['mode' => $mode, 'branch' => $branch] = $destinations->resolve($hasExplorerFilters);

        if ($branch !== null) {
            return view('public.destinations-single', $destinations->singleData($branch) + [
                'roomsUrl' => is_array($query['stay'] ?? null) ? route('branches.rooms', [
                    'branch' => $branch,
                    ...array_filter(Arr::only($query, ['check_in', 'check_out', 'guests']), 'is_string'),
                ]) : null,
            ]);
        }

        if ($mode === DestinationMode::Empty) {
            return view('public.destinations-empty');
        }

        return view('public.destinations', ['province' => null]);
    }

    public function province(Province $province): View
    {
        return view('public.destinations', [
            'province' => $province,
            'provinceIndexable' => $province->publicBranches()->where('seo_noindex', false)->exists(),
        ]);
    }
}
