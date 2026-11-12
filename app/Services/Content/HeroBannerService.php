<?php

declare(strict_types=1);

namespace App\Services\Content;

use App\Enums\User\Permission;
use App\Exceptions\Domain\InvalidAssignment;
use App\Models\HeroBanner;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;

/** Homepage hero banners: Super Admin managed, scheduled, safe call-to-action links. */
final class HeroBannerService
{
    public const MAX_LIVE = 6;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return Collection<int, HeroBanner> */
    public function liveBanners(): Collection
    {
        return HeroBanner::query()->live()->orderBy('sort_order')->orderByDesc('id')->limit(self::MAX_LIVE)->get();
    }

    /** @param array<string, mixed> $data */
    public function create(User $actor, array $data): HeroBanner
    {
        $this->authorize($actor);

        $banner = new HeroBanner;
        $banner->fill($this->sanitize($data));
        $banner->created_by = $actor->id;
        $banner->save();

        $this->audit->log('banner.created', $banner, ['title' => $banner->title], $actor);

        return $banner;
    }

    /** @param array<string, mixed> $data */
    public function update(User $actor, HeroBanner $banner, array $data): HeroBanner
    {
        $this->authorize($actor);

        $oldImage = $banner->image_path;
        $banner->fill($this->sanitize($data));
        $changes = array_keys($banner->getDirty());
        $banner->save();

        if ($oldImage !== $banner->image_path) {
            Storage::disk('public')->delete($oldImage);
        }

        if ($changes !== []) {
            $this->audit->log('banner.updated', $banner, ['fields' => $changes], $actor);
        }

        return $banner;
    }

    public function delete(User $actor, HeroBanner $banner): void
    {
        $this->authorize($actor);

        $path = $banner->image_path;
        $this->audit->log('banner.deleted', $banner, ['title' => $banner->title], $actor);
        $banner->delete();
        Storage::disk('public')->delete($path);
    }

    /**
     * Only same-site paths ("/destinations") or https URLs are allowed as links,
     * so a banner can never carry javascript:, data: or protocol-relative URLs.
     */
    public static function isSafeLink(?string $url): bool
    {
        if ($url === null || $url === '') {
            return true;
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_contains($url, '\\')) {
            return true;
        }

        return str_starts_with(strtolower($url), 'https://') && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function sanitize(array $data): array
    {
        if (array_key_exists('cta_url', $data)) {
            $url = trim((string) $data['cta_url']);

            if (! self::isSafeLink($url)) {
                throw new InvalidAssignment('The link must start with "/" or "https://".');
            }

            $data['cta_url'] = $url === '' ? null : $url;
        }

        return $data;
    }

    private function authorize(User $actor): void
    {
        if (! $actor->hasPermission(Permission::SettingsManage)) {
            throw new AuthorizationException('Only Super Admins can manage homepage banners.');
        }
    }
}
