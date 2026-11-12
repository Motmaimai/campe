<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\Branch\BranchService;
use App\Services\Branch\HighlightService;
use App\Services\Branch\ProvinceService;
use App\Services\Content\HeroBannerService;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

final class HomeController extends Controller
{
    public function __invoke(
        BranchService $branches,
        ProvinceService $provinces,
        HighlightService $highlights,
        HeroBannerService $banners,
    ): View {
        $today = CarbonImmutable::now((string) config('campe.display_timezone'))->startOfDay();

        return view('public.home', [
            'banners' => $banners->liveBanners(),
            'destinationOptions' => $branches->destinationOptions(),
            'stayKinds' => $highlights->stayKinds(),
            'featured' => $branches->featured(4),
            'provincesByRegion' => $provinces->withBranches()->groupBy(fn ($p) => $p->region->value),
            'stays' => $highlights->stays(8),
            'drinks' => $highlights->signatureDrinks(4),
            'reviews' => $highlights->latestReviews(3),
            'minDate' => $today->toDateString(),
            'defaultCheckIn' => $today->addDays(7)->toDateString(),
            'defaultCheckOut' => $today->addDays(8)->toDateString(),
        ]);
    }
}
