<?php

declare(strict_types=1);

namespace App\Services\Content;

use App\Data\HomepageConfig;
use App\Enums\Content\HomepageMode;
use App\Enums\User\Permission;
use App\Exceptions\Domain\InvalidAssignment;
use App\Models\AccommodationType;
use App\Models\Branch;
use App\Models\HomepageSetting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Reads and writes the homepage configuration (one `homepage_settings` row).
 * Reads are cached as a plain array; every save flushes the cache.
 */
final class HomepageSettingsService
{
    private const CACHE_KEY = 'homepage-settings:v2';

    public function __construct(private readonly AuditLogger $audit) {}

    public function current(): HomepageConfig
    {
        return HomepageConfig::fromArray(Cache::rememberForever(self::CACHE_KEY, function (): array {
            // attributesToArray(): enums become their values, json columns plain arrays — cache-safe.
            return Arr::only(HomepageSetting::query()->first()?->attributesToArray() ?? [], [
                'mode', 'featured_branch_id', 'hero_title', 'hero_subtitle', 'hero_image_path', 'cta_label', 'cta_url',
                'featured_amenity_ids', 'featured_accommodation_type_ids', 'sections', 'seo_title', 'seo_description', 'seo_image_path',
                'site_description', 'site_image_path', 'google_verification',
            ]);
        }));
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @param array<string, mixed> $data */
    public function update(User $actor, array $data): HomepageConfig
    {
        if (! $actor->hasPermission(Permission::SettingsManage)) {
            throw new AuthorizationException('Chỉ Quản trị hệ thống được cấu hình trang chủ.');
        }

        $clean = $this->validate($data);

        DB::transaction(function () use ($actor, $clean): void {
            $setting = HomepageSetting::query()->lockForUpdate()->first() ?? new HomepageSetting;
            $old = $setting->only(['hero_image_path', 'seo_image_path', 'site_image_path']);

            $setting->forceFill($clean + ['updated_by' => $actor->id])->save();

            foreach ($old as $key => $path) {
                if ($path && $path !== $setting->{$key}) {
                    DB::afterCommit(fn () => Storage::disk('public')->delete($path));
                }
            }

            $this->audit->log('homepage.settings_updated', $setting, [
                'mode' => $setting->mode->value,
                'featured_branch_id' => $setting->featured_branch_id,
            ], $actor);
        });

        self::flush();

        return $this->current();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        $data = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $data);
        $sectionKeys = array_keys(HomepageConfig::SINGLE_SECTIONS + HomepageConfig::MULTI_SECTIONS);

        $validator = Validator::make($data, [
            'mode' => ['required', Rule::enum(HomepageMode::class)],
            'featured_branch_id' => ['nullable', 'integer', Rule::requiredIf(($data['mode'] ?? null) === HomepageMode::Single->value)],
            'hero_title' => ['nullable', 'string', 'max:120'],
            'hero_subtitle' => ['nullable', 'string', 'max:255'],
            'hero_image_path' => ['nullable', 'string', 'max:255'],
            'cta_label' => ['nullable', 'string', 'max:40', 'required_with:cta_url'],
            'cta_url' => ['nullable', 'string', 'max:255'],
            'featured_amenity_ids' => ['nullable', 'array'],
            'featured_amenity_ids.*' => ['integer'],
            'featured_accommodation_type_ids' => ['nullable', 'array'],
            'featured_accommodation_type_ids.*' => ['integer'],
            'sections' => ['nullable', 'array'],
            'sections.*' => ['boolean'],
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:170'],
            'seo_image_path' => ['nullable', 'string', 'max:255'],
            'site_description' => ['nullable', 'string', 'max:170'],
            'site_image_path' => ['nullable', 'string', 'max:255'],
            'google_verification' => ['nullable', 'string', 'alpha_dash:ascii', 'max:255'],
        ], [
            'featured_branch_id.required' => 'Chế độ "Một cơ sở" cần chọn cơ sở nổi bật.',
            'cta_label.required_with' => 'Nhập chữ trên nút khi có liên kết nút.',
        ]);

        if ($validator->fails()) {
            throw new InvalidAssignment($validator->errors()->first());
        }

        if (! HeroBannerService::isSafeLink($data['cta_url'] ?? null)) {
            throw new InvalidAssignment('Liên kết nút phải bắt đầu bằng "/" hoặc "https://".');
        }

        $branch = null;
        if (! empty($data['featured_branch_id'])) {
            $branch = Branch::query()->publiclyVisible()->find((int) $data['featured_branch_id'])
                ?? throw new InvalidAssignment('Cơ sở nổi bật phải tồn tại và đang hiển thị công khai.');
        }

        // Featured rooms/amenities must belong to the featured branch; anything else is dropped.
        $typeIds = $branch === null ? [] : AccommodationType::query()->where('branch_id', $branch->id)
            ->whereIn('id', (array) ($data['featured_accommodation_type_ids'] ?? []))->pluck('id')->map(fn ($id) => (int) $id)->all();
        $amenityIds = $branch === null ? [] : $branch->amenities()
            ->whereIn('amenities.id', (array) ($data['featured_amenity_ids'] ?? []))->pluck('amenities.id')->map(fn ($id) => (int) $id)->all();

        $sections = [];
        foreach ((array) ($data['sections'] ?? []) as $key => $on) {
            if (in_array($key, $sectionKeys, true)) {
                $sections[$key] = (bool) $on;
            }
        }

        return [
            'mode' => HomepageMode::from((string) $data['mode']),
            'featured_branch_id' => $branch?->id,
            'hero_title' => $data['hero_title'] ?? null,
            'hero_subtitle' => $data['hero_subtitle'] ?? null,
            'hero_image_path' => $data['hero_image_path'] ?? null,
            'cta_label' => $data['cta_label'] ?? null,
            'cta_url' => $data['cta_url'] ?? null,
            'featured_amenity_ids' => array_values($amenityIds),
            'featured_accommodation_type_ids' => array_values($typeIds),
            'sections' => $sections,
            'seo_title' => $data['seo_title'] ?? null,
            'seo_description' => $data['seo_description'] ?? null,
            'seo_image_path' => $data['seo_image_path'] ?? null,
        ] + Arr::only($data, ['site_description', 'site_image_path', 'google_verification']);
    }
}
