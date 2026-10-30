<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\Branch\ProvinceService;
use Illuminate\Http\Response;

final class SitemapController extends Controller
{
    public function __invoke(ProvinceService $provinces): Response
    {
        $branches = Branch::query()->publiclyVisible()->with('scene:id,branch_id,status')->get(['id', 'slug', 'updated_at']);

        return response()
            ->view('public.sitemap', ['branches' => $branches, 'provinces' => $provinces->withBranches()])
            ->header('Content-Type', 'application/xml');
    }

    public function robots(): Response
    {
        $lines = app()->isProduction()
            ? ['User-agent: *', 'Disallow: /admin', 'Disallow: /account', 'Disallow: /reservations', 'Disallow: /orders', 'Disallow: /payments', 'Sitemap: '.route('sitemap')]
            : ['User-agent: *', 'Disallow: /'];

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain');
    }
}
