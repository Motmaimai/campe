<?php

declare(strict_types=1);

namespace Tests\Feature\Staff;

use App\Enums\Handover\HandoverStatus;
use App\Enums\Handover\IncidentKind;
use App\Enums\Handover\IncidentStatus;
use App\Enums\Handover\ItemCondition;
use App\Enums\Handover\SignerRole;
use App\Enums\Reservation\ReservationStatus;
use App\Exceptions\Domain\InvalidAssignment;
use App\Exceptions\Domain\InvalidStateTransition;
use App\Models\AccommodationType;
use App\Models\InventoryTemplate;
use App\Models\Reservation;
use App\Models\RoomHandover;
use App\Models\RoomHandoverItem;
use App\Models\User;
use App\Services\Handover\HandoverService;
use App\Services\Handover\IncidentService;
use App\Services\Stay\FolioService;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class HandoverTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    /** A tiny but valid PNG signature (60×30). */
    public static function signature(): string
    {
        $img = imagecreatetruecolor(60, 30);
        imageline($img, 2, 2, 58, 28, imagecolorallocate($img, 255, 255, 255));
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** @return array{Reservation, User, AccommodationType} */
    private function stayWithTemplate(int $units = 1): array
    {
        $branch = $this->branch();
        $type = $this->accommodationType($branch, units: $units);
        $template = InventoryTemplate::query()->create(['branch_id' => $branch->id, 'accommodation_type_id' => $type->id, 'name' => 'Lều chuẩn', 'terms' => 'Điều khoản đã duyệt']);
        $template->items()->createMany([
            ['name' => 'Remote', 'standard_quantity' => 1, 'is_required' => true, 'sort_order' => 1],
            ['name' => 'Khăn tắm', 'standard_quantity' => 2, 'is_required' => true, 'sort_order' => 2],
            ['name' => 'Đèn ngủ', 'standard_quantity' => 1, 'is_required' => false, 'sort_order' => 3],
        ]);

        return [$this->book($type, $this->stay(0, 2)), User::factory()->staff($branch)->create(), $type];
    }

    private function inspectAll(User $staff, RoomHandover $handover, array $overrides = []): void
    {
        foreach ($handover->items()->get() as $item) {
            [$qty, $cond] = $overrides[$item->name] ?? [$item->expected_quantity, ItemCondition::Good];
            app(HandoverService::class)->recordItem($staff, $item, $qty, $cond, null);
        }
    }

    /** Full signed check-in; returns the completed handover. */
    private function checkIn(Reservation $reservation, User $staff): RoomHandover
    {
        $svc = app(HandoverService::class);
        $handover = $svc->startCheckIn($staff, $reservation);
        $this->inspectAll($staff, $handover);
        $svc->lock($staff, $handover);
        $svc->signAsCustomer($handover, self::signature(), 'Nguyễn Khách', $staff, identityChecked: true);

        return $svc->signAsStaff($staff, $handover, self::signature())['handover'];
    }

    public function test_check_in_snapshot_signatures_pdf_and_reservation_state(): void
    {
        [$reservation, $staff] = $this->stayWithTemplate(units: 2);
        $svc = app(HandoverService::class);

        $handover = $svc->startCheckIn($staff, $reservation);
        $this->assertSame($handover->id, $svc->startCheckIn($staff, $reservation)->id, 'idempotent');
        $this->assertSame(3 * $reservation->fresh()->units()->count(), $handover->items()->count(), '3 items per assigned unit');
        $this->assertNotNull($handover->items()->first()->unit_name);
        $this->assertSame('Điều khoản đã duyệt', $handover->terms);

        try {
            $svc->lock($staff, $handover);
            $this->fail('Required items unchecked');
        } catch (InvalidAssignment) {
        }

        $this->inspectAll($staff, $handover);
        $handover = $svc->lock($staff, $handover);
        $this->assertSame(HandoverStatus::AwaitingSignatures, $handover->status);
        $this->assertTrue($svc->verify($handover));

        try {
            $svc->signAsStaff($staff, $handover, self::signature());
            $this->fail('Staff must sign after the guest');
        } catch (InvalidStateTransition) {
        }

        $svc->signAsCustomer($handover, self::signature(), 'Nguyễn Khách', $staff, identityChecked: true);
        $result = $svc->signAsStaff($staff, $handover, self::signature());

        $handover = $result['handover']->fresh(['signatures']);
        $this->assertNull($result['notice']);
        $this->assertSame(HandoverStatus::Completed, $handover->status);
        $this->assertCount(2, $handover->signatures);
        $this->assertTrue($svc->verify($handover));
        Storage::disk('local')->assertExists($handover->pdf_path);
        $this->assertSame(ReservationStatus::CheckedIn, $reservation->fresh()->status);
    }

    public function test_locked_or_signed_content_cannot_change(): void
    {
        [$reservation, $staff] = $this->stayWithTemplate();
        $handover = $this->checkIn($reservation, $staff);
        $item = $handover->items()->first();

        try {
            app(HandoverService::class)->recordItem($staff, $item, 0, ItemCondition::Missing, null);
            $this->fail('Signed handover edited');
        } catch (InvalidStateTransition) {
        }

        $this->expectException(\LogicException::class);
        $item->forceFill(['actual_quantity' => 9])->save(); // even bypassing the service
    }

    public function test_signing_link_is_single_use_version_bound_and_expires(): void
    {
        [$reservation, $staff] = $this->stayWithTemplate();
        $svc = app(HandoverService::class);
        $handover = $svc->startCheckIn($staff, $reservation);
        $this->inspectAll($staff, $handover);
        $svc->lock($staff, $handover);

        $url = $svc->issueSigningLink($staff, $handover);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

        // Reopening (edit) bumps the version: the old link is dead.
        $svc->reopen($staff, $handover);
        $svc->lock($staff, $handover);
        $this->assertFalse($svc->tokenIsValid($handover->fresh(), $q['token']));

        $url = $svc->issueSigningLink($staff, $handover);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $this->get($url)->assertOk()->assertSee('Remote');

        $svc->signAsCustomer($handover->fresh(), self::signature(), 'Khách', token: $q['token']);

        try {
            $svc->signAsCustomer($handover->fresh(), self::signature(), 'Khách', token: $q['token']);
            $this->fail('Replay accepted');
        } catch (AuthorizationException) {
        }

        $this->get($url)->assertForbidden();

        $this->travel(2)->hours();
        $other = $this->stayWithTemplate();
        $h2 = $svc->startCheckIn($other[1], $other[0]);
        $this->inspectAll($other[1], $h2);
        $svc->lock($other[1], $h2);
        $link = $svc->issueSigningLink($other[1], $h2);
        $this->travel(31)->minutes();
        $this->get($link)->assertForbidden();
    }

    public function test_check_out_compares_with_signed_check_in_snapshot_not_template(): void
    {
        [$reservation, $staff] = $this->stayWithTemplate();
        $this->checkIn($reservation, $staff);
        $svc = app(HandoverService::class);

        // Template edited after check-in must not matter.
        InventoryTemplate::query()->first()->items()->where('name', 'Khăn tắm')->update(['standard_quantity' => 5]);

        $out = $svc->startCheckOut($staff, $reservation->fresh());
        $towel = $out->items()->where('name', 'Khăn tắm')->first();
        $this->assertSame(2, $towel->expected_quantity);

        $this->inspectAll($staff, $out, ['Khăn tắm' => [1, ItemCondition::Good], 'Đèn ngủ' => [1, ItemCondition::MajorDamage], 'Remote' => [0, ItemCondition::Missing]]);
        $out = $svc->lock($staff, $out);

        $kinds = $out->incidents()->pluck('kind')->map->value->sort()->values()->all();
        $this->assertSame([IncidentKind::Damaged->value, IncidentKind::Missing->value, IncidentKind::QuantityMismatch->value], $kinds);

        // Guest refuses: no signature faked, findings disputed, staff can still close the document.
        $svc->recordRefusal($out, 'Khăn tắm đã thiếu từ đầu', $staff);
        $result = $svc->signAsStaff($staff, $out, self::signature());

        $this->assertSame(HandoverStatus::Disputed, $result['handover']->status);
        $this->assertNotNull($result['notice'], 'Open incidents block automatic check-out');
        $this->assertSame(3, $out->incidents()->where('status', IncidentStatus::Disputed)->count());
        $this->assertSame(ReservationStatus::CheckedIn, $reservation->fresh()->status);
        $this->assertNull($out->fresh('signatures')->signatureFor(SignerRole::Customer));
    }

    public function test_incident_charge_needs_permission_and_goes_to_folio(): void
    {
        [$reservation, $staff] = $this->stayWithTemplate();
        $this->checkIn($reservation, $staff);
        $svc = app(HandoverService::class);
        $out = $svc->startCheckOut($staff, $reservation->fresh());
        $this->inspectAll($staff, $out, ['Remote' => [0, ItemCondition::Missing]]);
        $svc->lock($staff, $out);
        $svc->signAsCustomer($out, self::signature(), 'Khách', $staff, identityChecked: true);
        $svc->signAsStaff($staff, $out, self::signature());

        $incident = $out->incidents()->sole();
        $this->assertSame(IncidentStatus::Acknowledged, $incident->status);
        $before = app(FolioService::class)->for($reservation->fresh())->total;

        try {
            app(IncidentService::class)->charge($staff, $incident, Money::of(150000), 'Mất remote');
            $this->fail('Staff cannot approve charges');
        } catch (AuthorizationException) {
        }

        $manager = User::factory()->branchAdmin($reservation->branch)->create();
        app(IncidentService::class)->charge($manager, $incident, Money::of(150000), 'Mất remote');

        $this->assertSame(IncidentStatus::Charged, $incident->fresh()->status);
        $this->assertTrue(app(FolioService::class)->for($reservation->fresh())->total->equals($before->plus(Money::of(150000))));
    }

    public function test_customer_absent_needs_manager_and_cross_branch_is_refused(): void
    {
        [$reservation, $staff] = $this->stayWithTemplate();
        $this->checkIn($reservation, $staff);
        $svc = app(HandoverService::class);
        $out = $svc->startCheckOut($staff, $reservation->fresh());
        $this->inspectAll($staff, $out);
        $svc->lock($staff, $out);

        try {
            $svc->markCustomerAbsent($staff, $out, 'Khách đi sớm');
            $this->fail('Staff cannot mark absent');
        } catch (AuthorizationException) {
        }

        $otherStaff = User::factory()->staff($this->branch())->create();
        try {
            $svc->startCheckOut($otherStaff, $reservation);
            $this->fail('Cross-branch');
        } catch (AuthorizationException) {
        }

        $svc->markCustomerAbsent(User::factory()->branchAdmin($reservation->branch)->create(), $out, 'Khách đi sớm');
        $result = $svc->signAsStaff($staff, $out, self::signature());
        $this->assertSame(HandoverStatus::Disputed, $result['handover']->status);
        // No incidents, so ReservationService::checkOut is attempted — and its existing folio rule still applies.
        $this->assertStringContainsString('thanh toán', (string) $result['notice']);
        $this->assertSame(ReservationStatus::CheckedIn, $reservation->fresh()->status);
    }

    public function test_no_template_and_unsigned_check_in_are_reported(): void
    {
        $branch = $this->branch();
        $reservation = $this->book($this->accommodationType($branch), $this->stay(0, 1));
        $staff = User::factory()->staff($branch)->create();

        try {
            app(HandoverService::class)->startCheckIn($staff, $reservation);
            $this->fail('No template');
        } catch (InvalidAssignment) {
        }

        $this->expectException(InvalidStateTransition::class);
        app(HandoverService::class)->startCheckOut($staff, $reservation); // not checked in
    }

    public function test_large_checklist_inspects_without_query_explosion(): void
    {
        [$reservation, $staff] = $this->stayWithTemplate();
        InventoryTemplate::query()->first()->items()->createMany(
            collect(range(1, 120))->map(fn ($i) => ['name' => "Mục $i", 'standard_quantity' => 1, 'is_required' => false, 'sort_order' => 10 + $i])->all()
        );
        $handover = app(HandoverService::class)->startCheckIn($staff, $reservation);
        $this->assertSame(123, RoomHandoverItem::query()->where('room_handover_id', $handover->id)->count());

        $this->inspectAll($staff, $handover);
        \DB::enableQueryLog();
        app(HandoverService::class)->lock($staff, $handover);
        $this->assertLessThan(30, count(\DB::getQueryLog()));
    }
}
