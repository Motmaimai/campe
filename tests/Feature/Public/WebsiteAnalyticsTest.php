<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Data\DateRange;
use App\Models\User;
use App\Services\Analytics\WebsiteAnalytics;
use App\Services\Analytics\WebsiteTracking;
use App\Services\Payment\PaymentService;
use App\Services\Payment\RefundService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class WebsiteAnalyticsTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    public function test_measurement_is_on_by_default_and_the_panel_starts_closed(): void
    {
        config(['campe.analytics.enabled' => true]);

        foreach ([null, true, false] as $consent) {
            $this->withSession(['analytics.consent' => $consent])->get(route('home'))->assertOk()
                ->assertSee('data-allowed="'.($consent === false ? 'no' : 'yes').'"', false)
                ->assertSee('aria-expanded="false">Đóng', false)
                ->assertDontSee('Bạn có muốn cho phép');
        }
    }

    public function test_collection_runs_without_asking_until_turned_off_and_deduplicates(): void
    {
        $branch = $this->branch();
        $event = ['id' => (string) Str::uuid(), 'name' => 'page_view', 'path' => '/co-so/'.$branch->slug];
        $data = ['events' => [$event], 'source' => 'email', 'device' => 'mobile', 'campaign' => 'mua-he'];

        $this->withHeader('User-Agent', 'ExampleBot')->postJson(route('analytics.events'), $data)->assertNoContent();
        $this->assertDatabaseCount('analytics_events', 0);
        $this->withHeader('User-Agent', 'Mozilla/5.0')->postJson(route('analytics.events'), $data)->assertNoContent();
        $this->postJson(route('analytics.events'), $data)->assertNoContent();
        $this->assertDatabaseHas('analytics_events', ['id' => $event['id'], 'branch_id' => $branch->id]);
        $this->assertDatabaseCount('analytics_events', 1);

        $data['events'][0]['name'] = 'booking_confirmed';
        $this->postJson(route('analytics.events'), $data)->assertUnprocessable();
        $data['events'][0]['name'] = 'page_view';
        $data['events'][0]['email'] = 'pii@example.test';
        $this->postJson(route('analytics.events'), $data)->assertUnprocessable();
        unset($data['events'][0]['email']);

        // Turning it off deletes this browser's data and stops collection.
        $this->postJson(route('analytics.consent'), ['allowed' => false])->assertNoContent();
        $this->assertDatabaseCount('analytics_sessions', 0);
        $this->assertDatabaseCount('analytics_events', 0);
        $data['events'][0]['id'] = (string) Str::uuid();
        $this->postJson(route('analytics.events'), $data)->assertNoContent();
        $this->assertDatabaseCount('analytics_events', 0);

        // Turning it back on resumes.
        $this->postJson(route('analytics.consent'), ['allowed' => true])->assertNoContent();
        $this->postJson(route('analytics.events'), $data)->assertNoContent();
        $this->assertDatabaseCount('analytics_events', 1);
    }

    public function test_report_counts_a_server_booking_once_and_scopes_branch_traffic(): void
    {
        $branch = $this->branch();
        $reservation = $this->book($this->accommodationType($branch), $this->stay(2, 1));
        $other = $this->branch();
        $admin = User::factory()->branchAdmin($branch)->create();
        app(PaymentService::class)->recordOfflinePayment($admin, $reservation->payments()->sole());
        app(RefundService::class)->refund($admin, $reservation->payments()->sole(), '100000', 'Điều chỉnh');
        $session = session()->driver();
        $session->put('analytics.consent', true);
        $tracking = app(WebsiteTracking::class);
        $event = fn ($branch) => ['id' => (string) Str::uuid(), 'name' => 'page_view', 'path' => '/co-so/'.$branch->slug];
        $tracking->collect($session, [$event($branch), $event($other)], 'organic', null, 'desktop');
        $tracking->attribute($session, $reservation);
        $tracking->attribute($session, $reservation);

        $report = app(WebsiteAnalytics::class)->read($admin, DateRange::lastDays(1), null);
        $this->assertSame(1, $report['views']);
        $this->assertSame(1, $report['sessions']);
        $this->assertSame(1, $report['confirmed']);
        $this->assertSame(1, $report['convertedSessions']);
        $this->assertSame(1, $report['paid']);
        $this->assertSame('900000.00', $report['revenue']->toDecimal());
        $this->assertTrue($report['landings']->isEmpty());
        $this->assertDatabaseCount('analytics_bookings', 1);

        $this->actingAs($admin)->get('/admin/website-analytics')->assertOk()
            ->assertSee('Chuyển đổi đặt chỗ')->assertSee('Lưu lượng theo ngày')->assertSee('Nguồn truy cập và nội dung');
        $this->expectException(HttpException::class);
        app(WebsiteAnalytics::class)->read($admin, DateRange::lastDays(1), $other->id);
    }
}
