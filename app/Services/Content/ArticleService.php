<?php

declare(strict_types=1);

namespace App\Services\Content;

use App\Enums\Content\ArticleStatus;
use App\Enums\User\Permission;
use App\Exceptions\Domain\InvalidAssignment;
use App\Exceptions\Domain\InvalidStateTransition;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * News / journal articles: authoring (draft → scheduled / published →
 * archived), slugs, block sanitizing and the public listing queries.
 *
 * @see docs/ARTICLES.md
 */
final class ArticleService
{
    public const PER_PAGE = 9;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ArticleRenderer $renderer,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(User $actor, array $data): Article
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor, $data): Article {
            $article = new Article;
            $article->forceFill($this->attributes($data, null) + [
                'status' => ArticleStatus::Draft,
                'author_id' => $actor->id,
            ])->save();

            $this->audit->log('article.created', $article, ['title' => $article->title], $actor);

            return $article;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(User $actor, Article $article, array $data): Article
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor, $article, $data): Article {
            $article = Article::query()->lockForUpdate()->findOrFail($article->id);
            $article->forceFill($this->attributes($data, $article));
            $changed = array_keys($article->getDirty());
            $article->save();

            if ($changed !== []) {
                $this->audit->log('article.updated', $article, ['fields' => $changed], $actor);
            }

            return $article;
        });
    }

    public function publish(User $actor, Article $article): Article
    {
        return $this->transition($actor, $article, ArticleStatus::Published, CarbonImmutable::now());
    }

    public function schedule(User $actor, Article $article, CarbonImmutable $at): Article
    {
        if (! $at->isFuture()) {
            throw new InvalidAssignment('Chọn thời điểm đăng trong tương lai.');
        }

        return $this->transition($actor, $article, ArticleStatus::Scheduled, $at);
    }

    public function unpublish(User $actor, Article $article): Article
    {
        return $this->transition($actor, $article, ArticleStatus::Draft, null);
    }

    public function archive(User $actor, Article $article): Article
    {
        return $this->transition($actor, $article, ArticleStatus::Archived, null);
    }

    public function delete(User $actor, Article $article): void
    {
        $this->authorize($actor);

        if ($article->status !== ArticleStatus::Draft && $article->status !== ArticleStatus::Archived) {
            throw new InvalidStateTransition('Hãy chuyển bài về nháp hoặc lưu trữ trước khi xóa.');
        }

        $this->audit->log('article.deleted', $article, ['title' => $article->title, 'slug' => $article->slug], $actor);
        $article->delete();
    }

    /** @param array<string, mixed> $data */
    public function saveCategory(User $actor, ?ArticleCategory $category, array $data): ArticleCategory
    {
        $this->authorize($actor);
        $category ??= new ArticleCategory;

        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new InvalidAssignment('Nhập tên chuyên mục.');
        }
        $slug = Str::slug(filled($data['slug'] ?? null) ? (string) $data['slug'] : $name);
        if ($slug === '' || ArticleCategory::query()->where('slug', $slug)->when($category->exists, fn ($q) => $q->whereKeyNot($category->id))->exists()) {
            throw new InvalidAssignment('Đường dẫn chuyên mục đã tồn tại hoặc không hợp lệ.');
        }

        $category->forceFill([
            'name' => mb_substr($name, 0, 80),
            'slug' => mb_substr($slug, 0, 100),
            'description' => filled($data['description'] ?? null) ? mb_substr(trim((string) $data['description']), 0, 300) : null,
            'sort_order' => max(0, (int) ($data['sort_order'] ?? 0)),
        ])->save();

        $this->audit->log('article_category.saved', null, ['id' => $category->id, 'name' => $category->name], $actor);

        return $category;
    }

    public function deleteCategory(User $actor, ArticleCategory $category): void
    {
        $this->authorize($actor);

        if ($category->articles()->exists()) {
            throw new InvalidAssignment('Chuyên mục còn bài viết; hãy chuyển các bài sang chuyên mục khác trước.');
        }

        $this->audit->log('article_category.deleted', null, ['id' => $category->id, 'name' => $category->name], $actor);
        $category->delete();
    }

    // ---------------------------------------------------------------- public

    /** @return LengthAwarePaginator<int, Article> */
    public function publicList(?ArticleCategory $category = null, ?string $tagSlug = null, int $page = 1): LengthAwarePaginator
    {
        return Article::query()->live()
            ->with('category:id,name,slug')
            ->when($category, fn (Builder $q) => $q->where('article_category_id', $category->id))
            ->when($tagSlug !== null, fn (Builder $q) => $q->whereJsonContains('tag_slugs', $tagSlug))
            ->orderByDesc('published_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['id', 'article_category_id', 'title', 'slug', 'excerpt', 'cover_image_path', 'cover_image_alt', 'tags', 'published_at', 'reading_minutes'], 'trang', $page);
    }

    /** @return Collection<int, ArticleCategory> categories with at least one live article */
    public function publicCategories(): Collection
    {
        return ArticleCategory::query()
            ->whereHas('articles', fn (Builder $q) => $q->live())
            ->withCount(['articles' => fn (Builder $q) => $q->live()])
            ->orderBy('sort_order')->orderBy('name')
            ->get(['id', 'name', 'slug', 'description']);
    }

    /** Same category or shared tags first, then the latest. @return Collection<int, Article> */
    public function related(Article $article, int $limit = 3): Collection
    {
        $columns = ['id', 'article_category_id', 'title', 'slug', 'excerpt', 'cover_image_path', 'cover_image_alt', 'published_at', 'reading_minutes', 'tag_slugs'];
        $candidates = Article::query()->live()->whereKeyNot($article->id)
            ->with('category:id,name,slug')
            ->where(function (Builder $q) use ($article): void {
                $q->when($article->article_category_id, fn (Builder $w) => $w->orWhere('article_category_id', $article->article_category_id));
                foreach (array_slice($article->tag_slugs ?? [], 0, 8) as $slug) {
                    $q->orWhereJsonContains('tag_slugs', $slug);
                }
            })
            ->latest('published_at')->limit(20)->get($columns);

        $tags = $article->tag_slugs ?? [];
        $ranked = $candidates->sortByDesc(fn (Article $a): int => count(array_intersect($tags, $a->tag_slugs ?? [])) * 2
            + ($a->article_category_id === $article->article_category_id ? 1 : 0))->take($limit)->values();

        if ($ranked->count() < $limit) {
            $ranked = $ranked->concat(Article::query()->live()->whereKeyNot($article->id)
                ->whereKeyNot($ranked->pluck('id')->all())
                ->with('category:id,name,slug')
                ->latest('published_at')->limit($limit - $ranked->count())->get($columns));
        }

        return new Collection($ranked->all());
    }

    /**
     * Newest live articles for the reading sidebar, skipping the current one and any ids already shown.
     *
     * @param  list<int>  $exclude
     * @return Collection<int, Article>
     */
    public function latest(int $limit = 5, array $exclude = []): Collection
    {
        return Article::query()->live()
            ->when($exclude !== [], fn (Builder $q) => $q->whereKeyNot($exclude))
            ->with('category:id,name,slug')
            ->orderByDesc('published_at')->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'article_category_id', 'title', 'slug', 'cover_image_path', 'cover_image_alt', 'published_at', 'reading_minutes']);
    }

    /**
     * The live articles published just before and just after this one (by publish date).
     *
     * @return array{previous: ?Article, next: ?Article}
     */
    public function adjacent(Article $article): array
    {
        if ($article->published_at === null) {
            return ['previous' => null, 'next' => null];
        }

        $columns = ['id', 'title', 'slug', 'cover_image_path', 'cover_image_alt', 'published_at'];
        $at = $article->published_at;

        return [
            'previous' => Article::query()->live()->whereKeyNot($article->id)
                ->where(fn (Builder $q) => $q->where('published_at', '<', $at)->orWhere(fn (Builder $w) => $w->where('published_at', $at)->where('id', '<', $article->id)))
                ->orderByDesc('published_at')->orderByDesc('id')->first($columns),
            'next' => Article::query()->live()->whereKeyNot($article->id)
                ->where(fn (Builder $q) => $q->where('published_at', '>', $at)->orWhere(fn (Builder $w) => $w->where('published_at', $at)->where('id', '>', $article->id)))
                ->orderBy('published_at')->orderBy('id')->first($columns),
        ];
    }

    // ---------------------------------------------------------------- internals

    private function transition(User $actor, Article $article, ArticleStatus $to, ?CarbonImmutable $publishedAt): Article
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor, $article, $to, $publishedAt): Article {
            $article = Article::query()->lockForUpdate()->findOrFail($article->id);

            if (! $article->status->canTransitionTo($to)) {
                throw InvalidStateTransition::between('article', $article->status, $to);
            }

            if (in_array($to, ArticleStatus::liveCases(), true) && $article->blocks === []) {
                throw new InvalidAssignment('Bài viết cần ít nhất một khối nội dung trước khi đăng.');
            }

            $article->forceFill([
                'status' => $to,
                // Keep the original date when re-publishing an article that was already out.
                'published_at' => match ($to) {
                    ArticleStatus::Published => $article->published_at !== null && $article->published_at->isPast() ? $article->published_at : $publishedAt,
                    ArticleStatus::Scheduled => $publishedAt,
                    default => $article->published_at,
                },
            ])->save();

            $this->audit->log('article.'.$to->value, $article, ['title' => $article->title, 'published_at' => $article->published_at?->toIso8601String()], $actor);

            return $article;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, ?Article $existing): array
    {
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            throw new InvalidAssignment('Nhập tiêu đề bài viết.');
        }

        $slug = Str::slug(filled($data['slug'] ?? null) ? (string) $data['slug'] : $title);
        $slug = mb_substr($slug !== '' ? $slug : 'bai-viet', 0, 160);
        $base = $slug;
        for ($i = 2; Article::query()->where('slug', $slug)->when($existing, fn ($q) => $q->whereKeyNot($existing->id))->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        $tags = collect((array) ($data['tags'] ?? []))
            ->map(fn ($t): string => mb_substr(trim((string) $t), 0, 40))
            ->filter(fn (string $t): bool => $t !== '' && Str::slug($t) !== '')
            ->unique(fn (string $t): string => Str::slug($t))
            ->take(12)->values();

        $canonical = filled($data['canonical_url'] ?? null) ? trim((string) $data['canonical_url']) : null;
        if ($canonical !== null && ! preg_match('~^https://[^\s/$.?#].[^\s]*$~i', $canonical)) {
            throw new InvalidAssignment('URL canonical phải là địa chỉ https:// đầy đủ.');
        }

        $blocks = $this->renderer->sanitizeBlocks((array) ($data['blocks'] ?? []));

        return [
            'title' => mb_substr($title, 0, 160),
            'slug' => $slug,
            'excerpt' => filled($data['excerpt'] ?? null) ? mb_substr(trim((string) $data['excerpt']), 0, 300) : null,
            'article_category_id' => filled($data['article_category_id'] ?? null) ? ArticleCategory::query()->findOrFail((int) $data['article_category_id'])->id : null,
            'branch_id' => filled($data['branch_id'] ?? null) ? (int) $data['branch_id'] : null,
            'cover_image_path' => filled($data['cover_image_path'] ?? null) ? (string) $data['cover_image_path'] : null,
            'cover_image_alt' => filled($data['cover_image_alt'] ?? null) ? mb_substr(trim((string) $data['cover_image_alt']), 0, 180) : null,
            'blocks' => $blocks,
            'tags' => $tags->all(),
            'tag_slugs' => $tags->map(fn (string $t): string => Str::slug($t))->all(),
            'meta_title' => filled($data['meta_title'] ?? null) ? mb_substr(trim((string) $data['meta_title']), 0, 70) : null,
            'meta_description' => filled($data['meta_description'] ?? null) ? mb_substr(trim((string) $data['meta_description']), 0, 170) : null,
            'og_image_path' => filled($data['og_image_path'] ?? null) ? (string) $data['og_image_path'] : null,
            'canonical_url' => $canonical,
            'noindex' => (bool) ($data['noindex'] ?? false),
            'reading_minutes' => $this->renderer->readingMinutes($blocks),
        ];
    }

    private function authorize(User $actor): void
    {
        if (! $actor->hasPermission(Permission::ArticlesManage)) {
            throw new AuthorizationException('Bạn không có quyền quản lý bài viết.');
        }
    }
}
