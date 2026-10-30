<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\Branch\BranchService;
use App\Services\Branch\HighlightService;
use App\Services\Branch\ProvinceService;
use Illuminate\View\View;

final class HomeController extends Controller
{
    public function __invoke(BranchService $branches, ProvinceService $provinces, HighlightService $highlights): View
    {
        return view('public.home', [
            'featured' => $branches->featured(4),
            'provinces' => $provinces->withBranches(),
            'stays' => $highlights->stays(4),
            'drinks' => $highlights->signatureDrinks(6),
            'reviews' => $highlights->latestReviews(3),
        ]);
    }
}
