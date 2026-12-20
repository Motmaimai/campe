<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Enums\User\Permission;
use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Services\Content\ArticleRenderer;
use App\Services\Content\ArticleService;
use App\Support\PublicSeo;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Public news / journal pages (/tin-tuc). */
final class ArticleController extends Controller
{
    public function __construct(private readonly ArticleService $articles) {}

    public function index(Request $request): View
    {
        return $this->listing($request, null, null, null);
    }

    public function category(Request $request, ArticleCategory $category): View
    {
        return $this->listing($request, $category, null, null);
    }

    public function tag(Request $request, string $tag): View
    {
        $articles = $this->articles->publicList(null, $tag, $this->page($request));
        abort_if($articles->isEmpty() && $this->page($request) === 1, 404);
        $label = collect($articles->items())->flatMap(fn (Article $a) => $a->tags ?? [])
            ->first(fn (string $t): bool => Str::slug($t) === $tag) ?? $tag;

        return $this->listing($request, null, $tag, $label, $articles);
    }

    public function show(Request $request, Article $article, ArticleRenderer $renderer): View
    {
        $preview = ! $article->isLive();
        // Drafts and scheduled articles are visible only to editors (preview, never indexed).
        abort_if($preview && ! $request->user()?->hasPermission(Permission::ArticlesManage), 404);

        $article->load(['category:id,name,slug', 'branch:id,name,slug']);
        $content = $renderer->prepare($article);
        $canonical = $article->canonical_url ?: PublicSeo::canonical(route('articles.show', $article));
        $breadcrumbs = array_filter([
            __('Trang chủ') => route('home'),
            __('Tin tức') => route('articles.index'),
            $article->category?->name => $article->category ? route('articles.category', $article->category) : null,
            $article->title => route('articles.show', $article),
        ], fn ($url, $name) => $url !== null && $name !== '', ARRAY_FILTER_USE_BOTH);

        $related = $this->articles->related($article);

        return view('public.articles.show', [
            'article' => $article,
            'content' => $content,
            'preview' => $preview,
            'canonical' => $canonical,
            'related' => $related,
            'latest' => $this->articles->latest(5, [$article->id]),
            'categories' => $this->articles->publicCategories(),
            'adjacent' => $this->articles->adjacent($article),
            'schema' => $renderer->schema($article, $canonical, $content['faq']),
            'breadcrumbs' => PublicSeo::breadcrumbs($breadcrumbs),
        ]);
    }

    private function listing(Request $request, ?ArticleCategory $category, ?string $tag, ?string $tagLabel, $articles = null): View
    {
        $page = $this->page($request);
        $articles ??= $this->articles->publicList($category, $tag, $page);
        abort_if($page > 1 && $articles->isEmpty(), 404);

        return view('public.articles.index', [
            'articles' => $articles,
            'categories' => $this->articles->publicCategories(),
            'category' => $category,
            'tag' => $tag,
            'tagLabel' => $tagLabel,
        ]);
    }

    private function page(Request $request): int
    {
        $page = $request->query('trang', '1');

        return is_string($page) && ctype_digit($page) && strlen($page) < 6 ? max(1, (int) $page) : 1;
    }
}
