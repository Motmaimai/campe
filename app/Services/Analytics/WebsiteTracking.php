<?php

declare(strict_types=1);

namespace App\Services\Analytics;

use App\Models\Branch;
use App\Models\Reservation;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WebsiteTracking
{
    public const CLIENT_EVENTS = ['page_view', 'booking_started', 'booking_submitted', 'availability_search', 'user_engagement', 'payment_started'];

    /**
     * Measurement is on by default; only a visitor who turned it off in
     * "Cài đặt đo lường" (consent === false) is excluded.
     */
    public static function allowed(Session $session): bool
    {
        return $session->get('analytics.consent') !== false;
    }

    public function collect(Session $session, array $events, string $source, ?string $campaign, string $device): void
    {
        if (! self::allowed($session)) {
            return;
        }

        $rows = [];
        $contexts = [];
        foreach ($events as $event) {
            $path = $event['path'];
            if (! array_key_exists($path, $contexts)) {
                $contexts[$path] = $this->context($path);
            }
            if (($context = $contexts[$path]) !== null) {
                $name = $event['name'];
                if ((in_array($name, ['booking_started', 'booking_submitted'], true) && ! str_starts_with($event['path'], '/checkout/stay/'))
                    || ($name === 'payment_started' && ! str_starts_with($event['path'], '/checkout/stay/'))
                    || ($name === 'availability_search' && $context['branch_id'] === null)) {
                    continue;
                }

                $rows[] = $context + ['id' => $event['id'], 'event' => $name, 'path' => $event['path'], 'recorded_at' => now()];
            }
        }
        if ($rows === []) {
            return;
        }

        $existing = $session->get('analytics.id');
        DB::transaction(function () use ($session, $existing, $rows, $source, $campaign, $device): void {
            $active = $existing !== null && DB::table('analytics_sessions')->where('id', $existing)
                ->where('last_seen_at', '>=', now()->subMinutes(30))->exists();
            $id = $active ? $existing : (string) Str::uuid();
            if (! $active) {
                DB::table('analytics_sessions')->insert([
                    'id' => $id, 'source' => $source, 'campaign' => $campaign, 'device' => $device,
                    'landing' => $rows[0]['path'], 'started_at' => now(), 'last_seen_at' => now(),
                ]);
            }
            $inserted = DB::table('analytics_events')->insertOrIgnore(array_map(fn ($row) => $row + ['session_id' => $id], $rows));
            if (! $active && $inserted === 0) {
                DB::table('analytics_sessions')->where('id', $id)->delete();

                return;
            }
            if ($inserted > 0) {
                DB::table('analytics_sessions')->where('id', $id)->update(['last_seen_at' => now()]);
            }
            $session->put('analytics.id', $id);
            if (! $active) {
                $session->push('analytics.ids', $id);
            }
        });
    }

    public function withdraw(Session $session): void
    {
        $ids = $session->get('analytics.ids', []);
        $session->put('analytics.consent', false);
        if ($ids !== []) {
            DB::table('analytics_sessions')->whereIn('id', $ids)->delete();
        }
        $session->forget(['analytics.id', 'analytics.ids']);
    }

    public function attribute(Session $session, Reservation $reservation): void
    {
        if (! config('campe.analytics.enabled') || ! self::allowed($session) || ! $session->get('analytics.id')) {
            return;
        }

        $id = $session->get('analytics.id');
        if (DB::table('analytics_sessions')->where('id', $id)->where('last_seen_at', '>=', now()->subMinutes(30))->exists()) {
            DB::table('analytics_bookings')->insertOrIgnore(['reservation_id' => $reservation->id, 'session_id' => $id]);
        }
    }

    private function context(string $path): ?array
    {
        if (in_array($path, ['/', '/diem-den', '/tim-kiem'], true)) {
            return ['branch_id' => null, 'accommodation_type_id' => null];
        }

        if (! preg_match('~^/(?:co-so|checkout/stay)/([a-z0-9-]+)(?:/luu-tru(?:/([a-z0-9-]+))?)?$~D', $path, $parts)) {
            return null;
        }
        if (str_starts_with($path, '/checkout/') && count(explode('/', $path)) !== 4) {
            return null;
        }

        $branch = Branch::query()->publiclyVisible()->where('slug', $parts[1])->first();
        if (! $branch) {
            return null;
        }
        $stay = isset($parts[2]) ? $branch->accommodationTypes()->active()->where('slug', $parts[2])->value('id') : null;
        if (isset($parts[2]) && $stay === null) {
            return null;
        }

        return ['branch_id' => $branch->id, 'accommodation_type_id' => $stay];
    }
}
