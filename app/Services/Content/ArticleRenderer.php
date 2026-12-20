<?php

declare(strict_types=1);

namespace App\Services\Content;

use App\Enums\Promotion\PromotionState;
use App\Models\AccommodationType;
use App\Models\Article;
use App\Models\Branch;
use App\Models\Promotion;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Turns an article's stored blocks into render-ready data. Every block is
 * whitelisted and sanitized on save (sanitizeBlocks) and the rich text is
 * sanitized again on render, so a block can never inject script. Referenced
 * branches / stays / promotions are loaded here in one query each (no queries
 * in views).
 */
final class ArticleRenderer
{
    public const TYPES = [
        'hero', 'rich_text', 'image', 'gallery', 'image_text', 'quote',
        'booking_cta', 'branch_cards', 'stay_cards', 'faq', 'video', 'pricing',
    ];

    private const WORDS_PER_MINUTE = 200;

    /**
     * @param  array<int|string, mixed>  $blocks  Filament Builder state ({uuid: {type, data}}) or a list
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public function sanitizeBlocks(array $blocks): array
    {
        $clean = [];
        foreach (array_values($blocks) as $block) {
            $type = is_array($block) ? (string) ($block['type'] ?? '') : '';
            if (! in_array($type, self::TYPES, true)) {
                continue;
            }

            $data = $this->sanitizeData($type, (array) ($block['data'] ?? []));
            if ($data !== null) {
                $clean[] = ['type' => $type, 'data' => $data];
            }
        }

        return array_slice($clean, 0, 80);
    }

    /** @param list<array{type: string, data: array<string, mixed>}> $blocks */
    public function readingMinutes(array $blocks): int
    {
        $text = collect($blocks)->map(fn (array $b): string => $this->plainText($b))->implode(' ');
        $words = count(preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: []);

        return max(1, (int) ceil($words / self::WORDS_PER_MINUTE));
    }

    /**
     * @return array{blocks: list<array{type: string, data: array<string, mixed>}>, toc: list<array{id: string, text: string, level: int}>, faq: list<array{question: string, answer: string}>, branches: Collection<int, Branch>, stays: Collection<int, AccommodationType>, promotions: Collection<int, Promotion>}
     */
    public function prepare(Article $article): array
    {
        $blocks = $this->sanitizeBlocks($article->blocks ?? []);
        $toc = [];
        $faq = [];
        $usedIds = [];

        $anchor = function (string $text) use (&$usedIds): string {
            $id = Str::slug($text) ?: 'muc';
            $base = $id;
            for ($i = 2; in_array($id, $usedIds, true); $i++) {
                $id = $base.'-'.$i;
            }
            $usedIds[] = $id;

            return $id;
        };

        foreach ($blocks as $i => $block) {
            $data = $block['data'];

            foreach (['content'] as $field) {
                if (isset($data[$field])) {
                    $data[$field] = $this->withHeadingAnchors(Str::sanitizeHtml((string) $data[$field]), $toc, $anchor);
                }
            }

            if (in_array($block['type'], ['faq', 'pricing', 'branch_cards', 'stay_cards', 'image_text'], true) && filled($data['heading'] ?? null)) {
                $data['anchor'] = $anchor((string) $data['heading']);
                $toc[] = ['id' => $data['anchor'], 'text' => (string) $data['heading'], 'level' => 2];
            }

            if ($block['type'] === 'faq') {
                foreach ($data['items'] as $item) {
                    $faq[] = $item;
                }
            }

            $blocks[$i]['data'] = $data;
        }

        $ids = fn (string $type, string $key): array => collect($blocks)->where('type', $type)
            ->flatMap(fn (array $b): array => (array) ($b['data'][$key] ?? []))->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();

        $branchIds = array_values(array_unique([...$ids('branch_cards', 'branch_ids'), ...$ids('booking_cta', 'branch_ids')]));

        return [
            'blocks' => $blocks,
            'toc' => $toc,
            'faq' => $faq,
            'branches' => $branchIds === [] ? collect() : Branch::query()->publiclyVisible()->whereKey($branchIds)
                ->with(['province:id,name', 'scene:id,branch_id,status'])->get()->keyBy('id'),
            'stays' => ($stayIds = $ids('stay_cards', 'accommodation_type_ids')) === [] ? collect() : AccommodationType::query()->active()
                ->whereKey($stayIds)->whereHas('branch', fn ($q) => $q->publiclyVisible())->with('branch:id,name,slug')->get()->keyBy('id'),
            'promotions' => ($promoIds = $ids('pricing', 'promotion_ids')) === [] ? collect() : Promotion::query()->whereKey($promoIds)->get()
                ->filter(fn (Promotion $p): bool => $p->state() === PromotionState::Running)->keyBy('id'),
        ];
    }

    /**
     * JSON-LD graph: Article (+ BreadcrumbList, + FAQPage when the article has an FAQ block).
     *
     * @param  list<array{question: string, answer: string}>  $faq
     * @return array<string, mixed>
     */
    public function schema(Article $article, string $canonical, array $faq): array
    {
        $brand = (string) config('campe.brand.name');
        $graph = [array_filter([
            '@type' => 'Article',
            '@id' => $canonical.'#article',
            'headline' => Str::limit($article->title, 110, ''),
            'description' => $article->meta_description ?: $article->excerpt,
            'image' => ($image = $article->ogImageUrl()) ? [$image] : null,
            'datePublished' => $article->published_at?->toIso8601String(),
            'dateModified' => $article->updated_at?->toIso8601String(),
            'inLanguage' => 'vi',
            'mainEntityOfPage' => $canonical,
            'articleSection' => $article->category?->name,
            'keywords' => $article->tags ? implode(', ', $article->tags) : null,
            'author' => ['@type' => 'Organization', 'name' => $brand],
            'publisher' => ['@type' => 'Organization', 'name' => $brand],
        ])];

        if ($faq !== []) {
            $graph[] = [
                '@type' => 'FAQPage',
                'mainEntity' => array_map(fn (array $q): array => [
                    '@type' => 'Question',
                    'name' => $q['question'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q['answer']],
                ], $faq),
            ];
        }

        return ['@context' => 'https://schema.org', '@graph' => $graph];
    }

    public static function imageUrl(?string $path): ?string
    {
        return filled($path) ? Storage::disk('public')->url((string) $path) : null;
    }

    /** @return ?array{provider: string, id: string} */
    public static function parseVideo(string $url): ?array
    {
        if (preg_match('~^https://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $m)) {
            return ['provider' => 'youtube', 'id' => $m[1]];
        }

        if (preg_match('~^https://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d{5,12})~', $url, $m)) {
            return ['provider' => 'vimeo', 'id' => $m[1]];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $d
     * @return ?array<string, mixed> null drops the block (nothing usable in it)
     */
    private function sanitizeData(string $type, array $d): ?array
    {
        $str = fn (string $key, int $max): ?string => filled($d[$key] ?? null) && is_scalar($d[$key]) ? mb_substr(trim((string) $d[$key]), 0, $max) : null;
        $path = fn (string $key): ?string => $this->path($d[$key] ?? null);
        $idList = fn (string $key): array => array_values(array_unique(array_map('intval', array_filter((array) ($d[$key] ?? []), 'is_numeric'))));
        $link = function (string $key) use ($str): ?string {
            $url = $str($key, 255);

            return $url !== null && HeroBannerService::isSafeLink($url) ? $url : null;
        };

        $data = match ($type) {
            'hero' => [
                'heading' => $str('heading', 160), 'subheading' => $str('subheading', 300),
                'image' => $path('image'), 'alt' => $str('alt', 180),
                'cta_label' => $str('cta_label', 40), 'cta_url' => $link('cta_url'),
            ],
            'rich_text' => ['content' => $this->html($d['content'] ?? null)],
            'image' => [
                'image' => $path('image'), 'alt' => $str('alt', 180), 'caption' => $str('caption', 240),
                'width' => in_array($d['width'] ?? null, ['normal', 'wide', 'full'], true) ? $d['width'] : 'normal',
            ],
            'gallery' => [
                'heading' => $str('heading', 120),
                'items' => collect((array) ($d['items'] ?? []))->map(fn ($item): ?array => is_array($item) && ($p = $this->path($item['image'] ?? null)) !== null
                    ? ['image' => $p, 'alt' => mb_substr(trim((string) ($item['alt'] ?? '')), 0, 180), 'caption' => mb_substr(trim((string) ($item['caption'] ?? '')), 0, 200)]
                    : null)->filter()->take(24)->values()->all(),
            ],
            'image_text' => [
                'image' => $path('image'), 'alt' => $str('alt', 180), 'heading' => $str('heading', 160),
                'content' => $this->html($d['content'] ?? null),
                'image_position' => ($d['image_position'] ?? 'left') === 'right' ? 'right' : 'left',
            ],
            'quote' => ['quote' => $str('quote', 600), 'author' => $str('author', 80), 'role' => $str('role', 80)],
            'booking_cta' => [
                'heading' => $str('heading', 120), 'text' => $str('text', 300),
                'branch_ids' => array_slice($idList('branch_ids'), 0, 1),
                'button_label' => $str('button_label', 40),
            ],
            'branch_cards' => ['heading' => $str('heading', 120), 'branch_ids' => array_slice($idList('branch_ids'), 0, 6)],
            'stay_cards' => ['heading' => $str('heading', 120), 'accommodation_type_ids' => array_slice($idList('accommodation_type_ids'), 0, 6)],
            'faq' => [
                'heading' => $str('heading', 120) ?? 'Câu hỏi thường gặp',
                'items' => collect((array) ($d['items'] ?? []))->map(fn ($item): ?array => is_array($item) && filled($item['question'] ?? null) && filled($item['answer'] ?? null)
                    ? ['question' => mb_substr(trim((string) $item['question']), 0, 200), 'answer' => mb_substr(trim(strip_tags((string) $item['answer'])), 0, 1500)]
                    : null)->filter()->take(30)->values()->all(),
            ],
            'video' => ($video = self::parseVideo((string) ($d['url'] ?? ''))) === null ? null : [
                'url' => $str('url', 255), 'provider' => $video['provider'], 'video_id' => $video['id'],
                'title' => $str('title', 120), 'caption' => $str('caption', 240),
            ],
            'pricing' => [
                'heading' => $str('heading', 120), 'intro' => $str('intro', 300),
                'rows' => collect((array) ($d['rows'] ?? []))->map(fn ($row): ?array => is_array($row) && filled($row['label'] ?? null)
                    ? ['label' => mb_substr(trim((string) $row['label']), 0, 120), 'price' => mb_substr(trim((string) ($row['price'] ?? '')), 0, 60), 'note' => mb_substr(trim((string) ($row['note'] ?? '')), 0, 160)]
                    : null)->filter()->take(30)->values()->all(),
                'promotion_ids' => array_slice($idList('promotion_ids'), 0, 6),
            ],
        };

        if ($data === null) {
            return null;
        }

        $useful = match ($type) {
            'hero' => $data['heading'] !== null,
            'rich_text' => $data['content'] !== null,
            'image' => $data['image'] !== null,
            'gallery' => $data['items'] !== [],
            'image_text' => $data['image'] !== null || $data['content'] !== null,
            'quote' => $data['quote'] !== null,
            'branch_cards' => $data['branch_ids'] !== [],
            'stay_cards' => $data['accommodation_type_ids'] !== [],
            'faq' => $data['items'] !== [],
            'pricing' => $data['rows'] !== [] || $data['promotion_ids'] !== [],
            default => true,
        };

        return $useful ? $data : null;
    }

    private function html(mixed $content): ?string
    {
        if (is_array($content)) {
            $content = RichContentRenderer::make($content)->toUnsafeHtml();
        }

        $html = trim(Str::sanitizeHtml((string) $content));

        return $html === '' || trim(strip_tags($html)) === '' && ! str_contains($html, '<img') ? null : $html;
    }

    /** Uploaded files only: relative paths on the public disk, never URLs or traversal. */
    private function path(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = array_values($value)[0] ?? null;
        }

        $value = is_string($value) ? trim($value) : '';

        return $value !== '' && preg_match('~^[A-Za-z0-9/_.-]+$~', $value) && ! str_contains($value, '..') ? $value : null;
    }

    /**
     * Gives every h2/h3 an id for the table of contents.
     *
     * @param  list<array{id: string, text: string, level: int}>  $toc
     */
    private function withHeadingAnchors(string $html, array &$toc, callable $anchor): string
    {
        return (string) preg_replace_callback('~<h([23])(?:\s[^>]*)?>(.*?)</h\1>~is', function (array $m) use (&$toc, $anchor): string {
            $text = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5));
            if ($text === '') {
                return $m[0];
            }
            $id = $anchor($text);
            $toc[] = ['id' => $id, 'text' => $text, 'level' => (int) $m[1]];

            return '<h'.$m[1].' id="'.e($id).'">'.$m[2].'</h'.$m[1].'>';
        }, $html);
    }

    /** @param array{type: string, data: array<string, mixed>} $block */
    private function plainText(array $block): string
    {
        $parts = [];
        array_walk_recursive($block['data'], function ($value, $key) use (&$parts): void {
            if (is_string($value) && ! in_array($key, ['image', 'url', 'cta_url', 'provider', 'video_id', 'width', 'image_position'], true)) {
                $parts[] = strip_tags($value);
            }
        });

        return implode(' ', $parts);
    }
}
