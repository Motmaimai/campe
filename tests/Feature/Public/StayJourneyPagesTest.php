<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentPurpose;
use App\Livewire\Account\TripList;
use App\Livewire\Stay\CheckInWizard;
use App\Livewire\Stay\CheckOutSummary;
use App\Livewire\Stay\PayBalance;
use App\Models\User;
use App\Services\Reservation\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class StayJourneyPagesTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    public function test_hub_and_lists_render_in_vietnamese_for_the_owner_only(): void
    {
        $reservation = $this->book($this->accommodationType(), $this->stay(5, 2));
        $this->actingAs($reservation->user);

        $this->get(route('reservations.show', $reservation))->assertOk()
            ->assertSee('Hành trình lưu trú')->assertSee('Hóa đơn')->assertSee('Đặt chỗ đã được xác nhận');
        $this->get(route('reservations.index'))->assertOk()->assertSee('Chuyến đi của tôi')->assertSee($reservation->code);
        $this->get(route('orders.index'))->assertOk()->assertSee('Đơn hàng của tôi');
        $this->get(route('account'))->assertOk()->assertSee('Chuyến đi sắp tới')->assertSee('Lưu trú'); // bottom nav

        $this->actingAs($this->customer());
        $this->get(route('reservations.show', $reservation))->assertNotFound();
        $this->get(route('reservations.checkin', $reservation))->assertNotFound();
        $this->get(route('reservations.checkout', $reservation))->assertNotFound();
        $this->get(route('reservations.index'))->assertDontSee($reservation->code);
    }

    public function test_trip_list_search_and_tabs(): void
    {
        $customer = $this->customer();
        $a = $this->book($this->accommodationType(), $this->stay(5, 1), $customer);
        $b = $this->book($this->accommodationType(), $this->stay(9, 1), $customer);
        app(ReservationService::class)->cancel($b, $customer);
        $this->actingAs($customer);

        Livewire::test(TripList::class)->set('search', $a->code)->assertSee($a->code)->assertDontSee($b->code);
        Livewire::test(TripList::class)->set('tab', 'cancelled')->assertSee($b->code)->assertDontSee($a->code);
    }

    public function test_check_in_wizard_submits_a_request(): void
    {
        $reservation = $this->book($this->accommodationType(maxGuests: 3), $this->stay(1, 2));
        $this->actingAs($reservation->user);

        Livewire::test(CheckInWizard::class, ['reservation' => $reservation])
            ->call('next')                                      // 1 → 2
            ->set('guestName', '')->call('next')->assertHasErrors('guestName')
            ->set('guestName', 'Nguyễn An')->set('guestPhone', '0912345678')->call('next') // → 3
            ->call('incrementGuests')->call('incrementGuests')->call('incrementGuests')
            ->assertSet('guests', 3)                            // capped at capacity
            ->call('next')->call('next')->call('next')          // → 6
            ->call('submit')->assertHasErrors('confirmed')
            ->set('confirmed', true)->call('submit')
            ->assertRedirect(route('reservations.checkin', $reservation));

        $this->assertNotNull($reservation->fresh()->checkin_requested_at);
        $this->assertSame(3, $reservation->fresh()->guests);
        $this->get(route('reservations.checkin', $reservation))->assertSee('Đã gửi yêu cầu nhận phòng')->assertSee('Đây không phải mã thanh toán');
    }

    public function test_check_out_page_shows_the_folio_and_sends_the_request(): void
    {
        $branch = $this->branch();
        $reservation = $this->book($this->accommodationType($branch), $this->stay(0, 1));
        app(ReservationService::class)->checkIn(User::factory()->staff($branch)->create(), $reservation);
        $this->actingAs($reservation->user);

        Livewire::test(CheckOutSummary::class, ['reservation' => $reservation->fresh()])
            ->assertSee('Tổng hợp chi phí lưu trú')->assertSee('1.000.000 ₫')
            ->call('requestCheckOut')->assertSee('Đã gửi yêu cầu trả phòng');

        $this->assertNotNull($reservation->fresh()->checkout_requested_at);
    }

    public function test_pay_balance_creates_a_vietqr_payment_for_the_chosen_amount(): void
    {
        $reservation = $this->book($this->accommodationType(), $this->stay(3, 1));
        $this->actingAs($reservation->user);

        Livewire::test(PayBalance::class, ['reservation' => $reservation])
            ->set('mode', 'partial')->set('amount', '300.000')->call('start')
            ->assertHasNoErrors()->assertSee('vietqr-code', false);

        $payment = $reservation->payments()->where('purpose', PaymentPurpose::Balance)->sole();
        $this->assertSame(PaymentMethod::VietQr, $payment->method);
        $this->assertSame('300000.00', $payment->amount);

        Livewire::test(PayBalance::class, ['reservation' => $reservation])
            ->set('mode', 'partial')->set('amount', '5000000')->call('start')->assertHasErrors('amount');
    }
}
