<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Enums\Content\DestinationMode;
use App\Http\Controllers\Controller;
use App\Models\AccommodationType;
use App\Models\Article;
use App\Models\Branch;
use App\Models\Province;
use App\Services\Content\DestinationService;
use App\Support\PublicSeo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;

final class SitemapController extends Controller
{
    private const PAGE_SIZE = 10000;

    public function __invoke(DestinationService $destinations): Response
    {
        $branches = $this->branches()->count();
        $stays = $this->stays()->count();
        $articles = $this->articles()->count();

        if ($branches * 4 + $stays + $articles + 100 > 49000) {
            $segments = [route('sitemap.segment', ['group' => 'pages', 'page' => 1])];
            foreach (['branches' => $branches, 'stays' => $stays, 'articles' => $articles] as $group => $count) {
                for ($page = 1; $page <= intdiv($count + self::PAGE_SIZE - 1, self::PAGE_SIZE); $page++) {
                    $segments[] = route('sitemap.segment', ['group' => $group, 'page' => $page]);
                }
            }

            return response()->view('public.sitemap-index', ['segments' => $segments])->header('Content-Type', 'application/xml');
        }

        return $this->xml([
            'urls' => $this->pages($destinations),
            'branches' => $this->branches()->with('scene:id,branch_id,status')->get(),
            'stays' => $this->stays()->with('branch:id,slug')->get(),
            'articles' => $this->articles()->get(),
        ]);
    }

    public function segment(string $group, string $page, DestinationService $destinations): Response
    {
        abort_unless(ctype_digit($page) && strlen($page) < 8 && (int) $page > 0, 404);
        $number = (int) $page;
        if ($group === 'pages') {
            abort_unless($number === 1, 404);

            return $this->xml(['urls' => $this->pages($destinations)]);
        }

        $items = match ($group) {
            'branches' => $this->branches()->with('scene:id,branch_id,status'),
            'stays' => $this->stays()->with('branch:id,slug'),
            'articles' => $this->articles(),
            default => abort(404),
        };
        $rows = $items->forPage($number, self::PAGE_SIZE)->get();
        abort_if($rows->isEmpty(), 404);

        return $this->xml([$group => $rows]);
    }

    public function robots(): Response
    {
        $lines = app()->isProduction() && ! config('campe.demo_mode')
            ? ['User-agent: *', 'Disallow: /admin', 'Disallow: /staff', 'Disallow: /api', 'Disallow: /account',
                'Disallow: /reservations', 'Disallow: /orders', 'Disallow: /payments', 'Disallow: /invoices',
                'Sitemap: '.PublicSeo::canonical(route('sitemap'))]
            : ['User-agent: *', 'Disallow: /'];

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain');
    }

    private function pages(DestinationService $destinations): array
    {
        $urls = [route('home'), route('policies')];
        $destination = $destinations->resolve(false);

        if ($destination['mode'] !== DestinationMode::Empty
            && ! ($destination['branch']?->seo_noindex ?? false)
            && $this->branches()->exists()) {
            $urls[] = route('destinations.index');
        }

        if ($this->articles()->exists()) {
            $urls[] = route('articles.index');
        }

        foreach (Province::query()->whereHas('publicBranches', fn (Builder $query) => $query->where('seo_noindex', false))->get(['id', 'slug']) as $province) {
            $urls[] = route('destinations.province', $province);
        }

        return $urls;
    }

    private function branches(): Builder
    {
        return Branch::query()->publiclyVisible()->where('seo_noindex', false)->orderBy('id')->select(['id', 'slug', 'updated_at']);
    }

    private function stays(): Builder
    {
        return AccommodationType::query()->active()
            ->whereHas('branch', fn (Builder $query) => $query->publiclyVisible()->where('seo_noindex', false))
            ->orderBy('id')->select(['id', 'branch_id', 'slug', 'updated_at']);
    }

    /** Live, indexable articles whose canonical is this site. */
    private function articles(): Builder
    {
        return Article::query()->live()->where('noindex', false)->whereNull('canonical_url')
            ->orderBy('id')->select(['id', 'slug', 'updated_at']);
    }

    private function xml(array $data): Response
    {
        return response()->view('public.sitemap', $data)->header('Content-Type', 'application/xml');
    }
}
