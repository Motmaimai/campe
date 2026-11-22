<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\Content\HomepageMode;
use Illuminate\Support\Facades\Storage;

/**
 * Homepage configuration as read by the public site. Built from a plain
 * array so it can be cached (cache stores refuse objects).
 */
final readonly class HomepageConfig
{
    /** Section key => label, single-branch layout. */
    public const SINGLE_SECTIONS = [
        'about' => 'Giới thiệu & điểm nổi bật',
        'rooms' => 'Chỗ ở',
        'coffee' => 'Cà phê & trải nghiệm',
        'gallery' => 'Thư viện ảnh',
        'location' => 'Vị trí & đường đi',
        'faq' => 'Chính sách & câu hỏi thường gặp',
        'reviews' => 'Đánh giá của khách',
    ];

    /** Section key => label, multi-branch layout. */
    public const MULTI_SECTIONS = [
        'destinations' => 'Điểm đến nổi bật',
        'regions' => 'Khám phá theo vùng miền',
        'stays' => 'Chỗ ở nổi bật',
        'coffee' => 'Quầy cà phê',
        'reviews' => 'Đánh giá của khách',
    ];

    /**
     * @param  list<int>  $featuredAmenityIds
     * @param  list<int>  $featuredTypeIds
     * @param  array<string, bool>  $sections
     */
    public function __construct(
        public HomepageMode $mode = HomepageMode::Auto,
        public ?int $featuredBranchId = null,
        public ?string $heroTitle = null,
        public ?string $heroSubtitle = null,
        public ?string $heroImagePath = null,
        public ?string $ctaLabel = null,
        public ?string $ctaUrl = null,
        public array $featuredAmenityIds = [],
        public array $featuredTypeIds = [],
        public array $sections = [],
        public ?string $seoTitle = null,
        public ?string $seoDescription = null,
        public ?string $seoImagePath = null,
        public ?string $siteDescription = null,
        public ?string $siteImagePath = null,
        public ?string $googleVerification = null,
    ) {}

    /** @param array<string, mixed> $a */
    public static function fromArray(array $a): self
    {
        return new self(
            HomepageMode::tryFrom((string) ($a['mode'] ?? '')) ?? HomepageMode::Auto,
            isset($a['featured_branch_id']) ? (int) $a['featured_branch_id'] : null,
            $a['hero_title'] ?? null,
            $a['hero_subtitle'] ?? null,
            $a['hero_image_path'] ?? null,
            $a['cta_label'] ?? null,
            $a['cta_url'] ?? null,
            array_values(array_map('intval', (array) ($a['featured_amenity_ids'] ?? []))),
            array_values(array_map('intval', (array) ($a['featured_accommodation_type_ids'] ?? []))),
            array_map('boolval', (array) ($a['sections'] ?? [])),
            $a['seo_title'] ?? null,
            $a['seo_description'] ?? null,
            $a['seo_image_path'] ?? null,
            $a['site_description'] ?? null,
            $a['site_image_path'] ?? null,
            $a['google_verification'] ?? null,
        );
    }

    /** Sections are on unless the admin switched them off. */
    public function shows(string $section): bool
    {
        return $this->sections[$section] ?? true;
    }

    public function heroImageUrl(): ?string
    {
        return $this->heroImagePath ? Storage::disk('public')->url($this->heroImagePath) : null;
    }

    public function seoImageUrl(): ?string
    {
        return $this->seoImagePath ? Storage::disk('public')->url($this->seoImagePath) : null;
    }

    public function siteImageUrl(): ?string
    {
        return $this->siteImagePath ? Storage::disk('public')->url($this->siteImagePath) : null;
    }
}
