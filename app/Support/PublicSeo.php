<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

final class PublicSeo
{
    public static function canonical(string $url): string
    {
        $root = rtrim((string) config('app.url'), '/');
        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        $query = parse_url($url, PHP_URL_QUERY);

        return $root.($path === '/' ? '' : $path).($query ? '?'.$query : '');
    }

    public static function description(?string $text, ?string $fallback = null): string
    {
        $clean = Str::squish(strip_tags((string) $text));

        return Str::limit($clean !== '' ? $clean : ($fallback ?? 'Tìm hiểu các điểm đến cắm trại, chỗ nghỉ và quầy cà phê của Campe tại Việt Nam.'), 165);
    }

    public static function internalLink(string $url): string
    {
        if (! str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return $url;
        }

        return preg_replace(
            ['~^/branches/([^/?#]+)/rooms(?=[?#]|$)~', '~^/branches/([^/?#]+)/menu(?=[?#]|$)~',
                '~^/branches/([^/?#]+)/experience(?=[?#]|$)~', '~^/branches(?=/)~',
                '~^/destinations(?=[/?#]|$)~', '~^/policies(?=[?#]|$)~', '~^/search(?=[?#]|$)~'],
            ['/co-so/$1/luu-tru', '/co-so/$1/thuc-don', '/co-so/$1/trai-nghiem', '/co-so',
                '/diem-den', '/chinh-sach', '/tim-kiem'],
            $url,
        ) ?? $url;
    }

    /** @param array<string, string> $items name => URL */
    public static function breadcrumbs(array $items): array
    {
        $entries = [];
        foreach ($items as $name => $url) {
            $entries[] = ['@type' => 'ListItem', 'position' => count($entries) + 1, 'name' => $name, 'item' => self::canonical($url)];
        }

        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $entries];
    }
}
