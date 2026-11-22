<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Enums\Handover\HandoverStatus;
use App\Enums\Handover\HandoverType;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Enums\User\Permission;
use App\Exceptions\Domain\DomainException;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\RoomHandover;
use App\Models\RoomInspectionIncident;
use App\Models\User;
use App\Services\Handover\HandoverService;
use App\Services\Handover\IncidentService;
use App\Services\Payment\PaymentService;
use App\Services\Reservation\ReservationService;
use App\Services\Staff\StayWorkflowService;
use App\Services\Stay\FolioService;
use App\Support\Money;
use App\Support\VietQr;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** One reservation at the desk: stay facts, folio, handovers, incidents and the actions allowed. */
#[Layout('components.layouts.staff', ['title' => 'Chi tiết đặt chỗ'])]
final class ReservationDetail extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $reservationId;

    public ?string $flash = null;

    public ?string $failure = null;

    /** @var array<int, string> incident id => note */
    public array $notes = [];

    /** @var array<int, string> incident id => amount (whole đồng) */
    public array $amounts = [];

    public string $reportItem = '';

    /** Pending VietQR payment shown to the guest (polls only while shown). */
    public ?int $qrPaymentId = null;

    public string $deskAmount = '';

    public string $deskMethod = 'cash';

    /** Cash handed over by the guest (optional) — shows the change. */
    public string $deskTendered = '';

    public string $deskNote = '';

    /** Screenshot / photo of the transfer (required for transfers). */
    public ?TemporaryUploadedFile $deskProof = null;

    public string $reportNote = '';

    public function mount(Reservation $reservation): void
    {
        // IDOR: another branch's reservation is simply not found.
        abort_unless($this->user()->hasPermission(Permission::ReservationsView) && $this->user()->canAccessBranch($reservation->branch_id), 404);
        $this->reservationId = $reservation->id;
    }

    /** Same automatic assignment check-in uses, done ahead so the room can be prepared. */
    public function assignUnits(ReservationService $reservations): void
    {
        $this->run(function () use ($reservations): void {
            $reservations->prepareForCheckIn($this->user(), $this->reservation());
            $this->flash = 'Đã gán chỗ.';
        });
    }

    public function showPaymentQr(PaymentService $payments): void
    {
        $this->run(fn () => $this->qrPaymentId = $payments->openDeskBalanceQr($this->user(), $this->reservation())->id);
    }

    public function hidePaymentQr(): void
    {
        $this->qrPaymentId = null;
    }

    /**
     * Money received at the desk (payments.collect_desk): cash, or a transfer
     * confirmed with a screenshot. PaymentService enforces the amount and audits.
     */
    public function collectPayment(PaymentService $payments): void
    {
        $this->validate([
            'deskProof' => [$this->deskMethod === 'transfer' ? 'required' : 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ], ['deskProof.required' => 'Vui lòng tải lên ảnh chụp giao dịch chuyển khoản.'], ['deskProof' => 'ảnh giao dịch']);

        $this->run(function () use ($payments): void {
            $amount = Money::of((int) preg_replace('/\D/', '', $this->deskAmount) ?: 0);
            $tendered = ($t = (int) preg_replace('/\D/', '', $this->deskTendered)) > 0 ? Money::of($t) : null;
            $method = $this->deskMethod === 'transfer' ? PaymentMethod::BankTransfer : PaymentMethod::Cash;

            $payment = $payments->collectAtDesk($this->user(), $this->reservation(), $amount, $method, $this->deskProof, $method === PaymentMethod::Cash ? $tendered : null, $this->deskNote ?: null);

            $change = $tendered && $method === PaymentMethod::Cash ? ' · tiền thối '.$tendered->minus($amount)->format() : '';
            $this->flash = 'Đã thu '.$payment->amountMoney()->format().' ('.$payment->method->getLabel().')'.$change.'.';
            $this->reset('deskAmount', 'deskTendered', 'deskNote', 'deskProof');
            $this->qrPaymentId = null;
        });
    }

    /** The guest paid the VietQR shown on screen: confirm it with the screenshot. */
    public function confirmQrTransfer(PaymentService $payments): void
    {
        $payment = $this->qrPaymentId ? Payment::query()->find($this->qrPaymentId) : null;
        $this->deskMethod = 'transfer';
        $this->deskAmount = $payment ? (string) intdiv($payment->amountMoney()->minor, 100) : $this->deskAmount;
        $this->collectPayment($payments);
    }

    public function startCheckIn(HandoverService $handovers): void
    {
        $this->run(fn () => $this->redirectRoute('staff.handovers.show', $handovers->startCheckIn($this->user(), $this->reservation())));
    }

    public function startCheckOut(HandoverService $handovers): void
    {
        $this->run(fn () => $this->redirectRoute('staff.handovers.show', $handovers->startCheckOut($this->user(), $this->reservation())));
    }

    /** Only when no inventory template covers the stay (nothing to hand over). */
    public function checkInWithoutHandover(ReservationService $reservations, HandoverService $handovers): void
    {
        $this->run(function () use ($reservations, $handovers): void {
            $reservation = $this->reservation();
            if ($handovers->hasTemplateFor($reservation)) {
                throw new AuthorizationException('Chỗ ở này có mẫu kiểm kê: hãy lập biên bản nhận phòng.');
            }
            $reservations->checkIn($this->user(), $reservation);
            $this->flash = 'Đã nhận phòng.';
        });
    }

    public function checkOut(ReservationService $reservations): void
    {
        $this->run(function () use ($reservations): void {
            $reservation = $this->reservation();
            $signedIn = $reservation->handovers()->where('type', HandoverType::CheckIn)->where('status', HandoverStatus::Completed)->exists();
            $outDone = $reservation->handovers()->where('type', HandoverType::CheckOut)->whereIn('status', [HandoverStatus::Completed, HandoverStatus::Disputed])->exists();

            if ($signedIn && ! $outDone) {
                throw new AuthorizationException('Cần hoàn tất biên bản kiểm tra trả phòng trước.');
            }

            $reservations->checkOut($this->user(), $reservation);
            $this->flash = 'Đã trả phòng.';
        });
    }

    public function retryHandover(int $handoverId, HandoverService $handovers): void
    {
        $this->run(function () use ($handoverId, $handovers): void {
            $handover = RoomHandover::query()->where('reservation_id', $this->reservationId)->findOrFail($handoverId);
            $notice = $handovers->applyToReservation($this->user(), $handover);
            $notice ? $this->failure = $notice : $this->flash = 'Đã cập nhật trạng thái đặt chỗ.';
        });
    }

    public function resolveNoCharge(int $incidentId, IncidentService $incidents): void
    {
        $this->run(function () use ($incidentId, $incidents): void {
            $incidents->resolveWithoutCharge($this->user(), $this->incident($incidentId), (string) ($this->notes[$incidentId] ?? ''));
            $this->flash = 'Đã đóng bất thường, không tính phí.';
        });
    }

    public function charge(int $incidentId, IncidentService $incidents): void
    {
        $this->run(function () use ($incidentId, $incidents): void {
            $amount = (int) preg_replace('/\D/', '', (string) ($this->amounts[$incidentId] ?? ''));
            $incidents->charge($this->user(), $this->incident($incidentId), Money::of($amount), (string) ($this->notes[$incidentId] ?? ''));
            $this->flash = 'Đã ghi phí bồi thường vào folio.';
        });
    }

    public function reportAfterCheckout(IncidentService $incidents): void
    {
        $this->run(function () use ($incidents): void {
            $incidents->reportAfterCheckout($this->user(), $this->reservation(), $this->reportItem, $this->reportNote);
            $this->reset('reportItem', 'reportNote');
            $this->flash = 'Đã ghi nhận sự cố để quản lý xem xét.';
        });
    }

    public function render(FolioService $folios, HandoverService $handovers, StayWorkflowService $workflow, PaymentService $payments): View
    {
        $reservation = $this->reservation()->load([
            'units:accommodation_units.id,name', 'accommodationType:id,name', 'branch:id,name,timezone,check_in_time,check_out_time',
            'payments' => fn ($q) => $q->latest('id'),
            'handovers.signatures', 'incidents.reportedBy:id,name',
        ]);
        $user = $this->user();
        $rules = $reservation->booking_policy_snapshot['rules'] ?? [];
        $timezone = $reservation->booking_policy_snapshot['timezone'] ?? $reservation->branch->timezone;
        $scheduledIn = CarbonImmutable::parse($reservation->check_in->toDateString().' '.($rules['check_in_time'] ?? $reservation->branch->check_in_time), $timezone);
        $scheduledOut = CarbonImmutable::parse($reservation->check_out->toDateString().' '.($rules['check_out_time'] ?? $reservation->branch->check_out_time), $timezone);
        $grace = $rules['arrival_grace_minutes'] ?? 0;
        $checkIn = $reservation->handovers->firstWhere('type', HandoverType::CheckIn);
        $checkOut = $reservation->handovers->firstWhere('type', HandoverType::CheckOut);

        $qr = null;
        if ($this->qrPaymentId !== null) {
            $payment = Payment::query()->where('payable_type', $reservation->getMorphClass())->where('payable_id', $reservation->id)->find($this->qrPaymentId);
            if ($payment?->status === PaymentStatus::Pending) {
                try {
                    $instruction = $payments->instructionFor($payment);
                    $qr = ['svg' => $instruction->qrPayload ? VietQr::svg($instruction->qrPayload) : null, 'amount' => $payment->amountMoney()->format(), 'auto' => $instruction->confirmsAutomatically];
                } catch (DomainException) {
                    $qr = null;
                }
            } elseif ($payment !== null && in_array($payment->status, PaymentStatus::capturedCases(), true)) {
                $this->flash = 'Đã nhận '.$payment->amountMoney()->format().' qua VietQR.';
                $this->qrPaymentId = null;
            }
        }

        return view('livewire.staff.reservation-detail', [
            'workflow' => $workflow->for($reservation),
            'qr' => $qr,
            'canCollect' => $user->hasPermission(Permission::PaymentsCollectDesk),
            'r' => $reservation,
            'scheduledIn' => $scheduledIn,
            'scheduledOut' => $scheduledOut,
            'earlyArrival' => ($reservation->checked_in_at ?? ($reservation->status === ReservationStatus::Confirmed && $reservation->check_in->eq($reservation->branch->today()) ? now() : $scheduledIn))->lt($scheduledIn->subMinutes($grace)),
            'lateDeparture' => ($reservation->checked_out_at ?? ($reservation->status === ReservationStatus::CheckedIn ? now() : $scheduledOut))->gt($scheduledOut->addMinutes($grace)),
            'earlyArrivalFee' => $rules['early_arrival_fee'] ?? 0,
            'lateDepartureFee' => $rules['late_departure_fee'] ?? 0,
            'folio' => in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedIn, ReservationStatus::CheckedOut], true) ? $folios->for($reservation) : null,
            'checkInHandover' => $checkIn,
            'checkOutHandover' => $checkOut,
            'needsHandover' => $reservation->status === ReservationStatus::Confirmed && $handovers->hasTemplateFor($reservation),
            'canOperate' => $user->hasPermission(Permission::ReservationsCheckIn),
            'canResolve' => $user->hasPermission(Permission::HandoverResolve),
            'isToday' => $reservation->check_in->lte($reservation->branch->today()),
        ])->title($reservation->code.' · '.$reservation->guest_name);
    }

    private function run(\Closure $action): void
    {
        $this->flash = $this->failure = null;

        try {
            $action();
        } catch (DomainException|AuthorizationException $e) {
            $this->failure = __($e->getMessage());
        }
    }

    private function incident(int $id): RoomInspectionIncident
    {
        return RoomInspectionIncident::query()->where('reservation_id', $this->reservationId)->findOrFail($id);
    }

    private function reservation(): Reservation
    {
        $reservation = Reservation::query()->findOrFail($this->reservationId);
        abort_unless($this->user()->canAccessBranch($reservation->branch_id), 404);

        return $reservation;
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
