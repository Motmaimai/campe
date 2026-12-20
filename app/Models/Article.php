<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Content\ArticleStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * News / journal article composed of ordered blocks (`blocks`: list of
 * {type, data}). Written and published only through ArticleService; rendered
 * through ArticleRenderer.
 */
class Article extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'blocks' => 'array',
            'tags' => 'array',
            'tag_slugs' => 'array',
            'status' => ArticleStatus::class,
            'published_at' => 'immutable_datetime',
            'noindex' => 'boolean',
            'reading_minutes' => 'integer',
        ];
    }

    /** @return BelongsTo<ArticleCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ArticleCategory::class, 'article_category_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** Public: published or scheduled, and its time has come. */
    public function scopeLive(Builder $query): void
    {
        $query->whereIn('status', ArticleStatus::liveCases())
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function isLive(): bool
    {
        return in_array($this->status, ArticleStatus::liveCases(), true)
            && $this->published_at !== null && $this->published_at->lte(now());
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function coverUrl(): ?string
    {
        return $this->cover_image_path ? Storage::disk('public')->url($this->cover_image_path) : null;
    }

    public function ogImageUrl(): ?string
    {
        return $this->og_image_path ? Storage::disk('public')->url($this->og_image_path) : $this->coverUrl();
    }

    public function seoTitle(): string
    {
        return filled($this->meta_title) ? (string) $this->meta_title : $this->title;
    }
}
