<?php

declare(strict_types=1);

namespace App\Services\Staff;

use App\Data\Folio;
use App\Enums\Accommodation\AccommodationUnitStatus;
use App\Enums\Handover\HandoverStatus;
use App\Enums\Handover\HandoverType;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Models\Reservation;
use App\Models\RoomHandover;
use App\Services\Handover\HandoverService;
use App\Services\Stay\FolioService;
use App\Support\Money;

/**
 * The desk checklist for one stay: what has been done, what to do now and
 * how much money is involved. Read-only — every action it points to runs
 * through the existing services (ReservationService, HandoverService,
 * PaymentService). Nothing here changes business rules: e.g. collecting the
 * room payment at check-in is recommended, settling is required only at
 * check-out (FolioService / ReservationService::checkOut).
 */
final class StayWorkflowService
{
    public const DONE = 'done';

    public const CURRENT = 'current';

    public const TODO = 'todo';

    public const SKIPPED = 'skipped';

    public const BLOCKED = 'blocked';

    public function __construct(
        private readonly FolioService $folios,
        private readonly HandoverService $handovers,
    ) {}

    /**
     * @return array{steps: list<array{key: string, title: string, state: string, detail: string}>, money: array<string, mixed>|null, next: ?string}
     */
    public function for(Reservation $r): array
    {
        $r->loadMissing(['units', 'branch', 'handovers.items', 'handovers.signatures', 'incidents']);
        $status = $r->status;
        $today = $r->branch->today();
        $active = in_array($status, [ReservationStatus::Confirmed, ReservationStatus::CheckedIn, ReservationStatus::CheckedOut], true);
        $folio = $active ? $this->folios->for($r) : null;

        /** @var RoomHandover|null $in */
        $in = $r->handovers->firstWhere('type', HandoverType::CheckIn);
        /** @var RoomHandover|null $out */
        $out = $r->handovers->firstWhere('type', HandoverType::CheckOut);
        $needsInventory = $status === ReservationStatus::Confirmed ? $this->handovers->hasTemplateFor($r) : $in !== null;
        $checkedIn = in_array($status, [ReservationStatus::CheckedIn, ReservationStatus::CheckedOut], true);
        $checkedOut = $status === ReservationStatus::CheckedOut;
        $openIncidents = $r->incidents->filter(fn ($i) => $i->status->isOpen())->count();
        $roomDue = $folio ? $this->positive($folio->roomTotal->plus($folio->chargesTotal)->minus($folio->discountsTotal)->minus($folio->paid)) : null;

        $steps = [];

        // 1. Booking confirmed (deposit/prepayment handled online).
        $steps[] = $this->step('booking', 'Xác nhận đặt chỗ', match (true) {
            $active => self::DONE,
            $status === ReservationStatus::PendingPayment => self::CURRENT,
            default => self::BLOCKED,
        }, match (true) {
            $active => 'Đặt chỗ đã được xác nhận.',
            $status === ReservationStatus::PendingPayment => 'Khách chưa hoàn tất thanh toán giữ chỗ. Chờ khách thanh toán hoặc liên hệ khách.',
            default => 'Đặt chỗ '.mb_strtolower($status->getLabel()).' — không cần xử lý thêm.',
        });

        // 2. Room ready and assigned.
        $units = $r->units;
        $notReady = $units->filter(fn ($u) => $u->status !== null && $u->status !== AccommodationUnitStatus::Active);
        $steps[] = $this->step('room', 'Kiểm tra & gán phòng', match (true) {
            ! $active => self::BLOCKED,
            $units->isNotEmpty() && $notReady->isEmpty() => self::DONE,
            default => self::TODO,
        }, match (true) {
            $units->isEmpty() => 'Chưa gán chỗ. Bấm “Gán chỗ tự động” để chọn chỗ trống phù hợp, rồi kiểm tra phòng sạch, đủ đồ trước khi khách đến.',
            $notReady->isNotEmpty() => 'Chỗ '.$notReady->pluck('name')->join(', ').' đang '.mb_strtolower((string) $notReady->first()->status?->getLabel()).'. Báo quản lý đổi chỗ.',
            default => 'Đã gán: '.$units->pluck('name')->join(', ').'. Kiểm tra phòng sạch, đủ đồ trước khi giao.',
        });

        // 3. Check-in inventory.
        $steps[] = $this->step('inventory_in', 'Kiểm kê khi nhận phòng', match (true) {
            ! $active => self::BLOCKED,
            ! $needsInventory => self::SKIPPED,
            $in?->status === HandoverStatus::Completed => self::DONE,
            default => self::TODO,
        }, match (true) {
            ! $needsInventory => 'Loại chỗ ở này chưa có mẫu kiểm kê — không cần lập biên bản.',
            $in === null => 'Lập biên bản: đếm từng tài sản cùng khách, ghi tình trạng, chụp ảnh chỗ hư hỏng, rồi mời khách ký.',
            default => $this->handoverProgress($in),
        });

        // 4. Collect the room payment (recommended at arrival).
        $steps[] = $this->step('payment_in', 'Thu tiền phòng', match (true) {
            ! $active => self::BLOCKED,
            $roomDue !== null && $roomDue->isZero() => self::DONE,
            default => self::TODO,
        }, $roomDue === null ? '—' : ($roomDue->isZero()
            ? 'Tiền phòng đã thanh toán đủ.'
            : 'Còn phải thu tiền phòng '.$roomDue->format().'. Nên thu khi nhận phòng (bắt buộc trước khi trả phòng).'));

        // 5. Hand over the room (check-in).
        $steps[] = $this->step('check_in', 'Giao phòng (nhận phòng)', match (true) {
            $checkedIn => self::DONE,
            ! $active => self::BLOCKED,
            default => self::TODO,
        }, match (true) {
            $checkedIn => 'Khách nhận phòng lúc '.$r->checked_in_at?->setTimezone($r->branch->timezone)->format('H:i d/m').'.',
            $today->lt($r->check_in) => 'Nhận phòng từ ngày '.$r->check_in->format('d/m/Y').' (sau '.($r->booking_policy_snapshot['rules']['check_in_time'] ?? substr((string) $r->branch->check_in_time, 0, 5)).').',
            $needsInventory && $in?->status !== HandoverStatus::Completed => 'Hoàn tất biên bản kiểm kê trước; nhận phòng sẽ được ghi tự động khi hai bên ký.',
            default => 'Giao chìa khóa, hướng dẫn khách, bấm “Nhận phòng”.',
        });

        // 6. During the stay.
        $steps[] = $this->step('stay', 'Trong thời gian lưu trú', match (true) {
            $checkedOut => self::DONE,
            $checkedIn => self::TODO,
            default => self::BLOCKED,
        }, $folio
            ? 'Đồ uống ghi vào lưu trú: '.$folio->ordersTotal->format().' · phụ phí: '.$folio->chargesTotal->format().'.'
            : '—');

        // 7. Check-out inspection, compared with the signed check-in record.
        $steps[] = $this->step('inventory_out', 'Kiểm tra trả phòng', match (true) {
            ! $checkedIn => self::BLOCKED,
            $in === null => self::SKIPPED,
            $out?->status->isFinal() && $openIncidents === 0 => self::DONE,
            $out?->status->isFinal() => self::TODO,
            default => self::TODO,
        }, match (true) {
            ! $checkedIn => 'Khi khách trả phòng: kiểm tra lại tài sản so với biên bản nhận phòng đã ký.',
            $in === null => 'Không có biên bản nhận phòng — kiểm tra phòng như thường lệ.',
            $out === null => 'Kiểm tra lại từng tài sản so với biên bản nhận phòng đã ký; chỗ khác biệt sẽ được tô đỏ.',
            $openIncidents > 0 => $openIncidents.' bất thường chờ quản lý xử lý (ghi phí hoặc không tính phí) trước khi trả phòng.',
            default => $this->handoverProgress($out),
        });

        // 8. Settle the folio.
        $steps[] = $this->step('settle', 'Thu tiền còn lại', match (true) {
            ! $checkedIn || $folio === null => self::BLOCKED,
            $folio->isSettled() => self::DONE,
            default => self::TODO,
        }, $folio === null ? '—' : ($folio->isSettled()
            ? 'Đã thu đủ.'
            : 'Còn phải thu '.$folio->balance->format().' (phòng, phụ phí, đồ uống ghi lưu trú). Thu đủ trước khi trả phòng.'));

        // 9. Check-out.
        $steps[] = $this->step('check_out', 'Trả phòng', match (true) {
            $checkedOut => self::DONE,
            ! $checkedIn => self::BLOCKED,
            default => self::TODO,
        }, $checkedOut
            ? 'Khách trả phòng lúc '.$r->checked_out_at?->setTimezone($r->branch->timezone)->format('H:i d/m').'.'
            : 'Thu hồi chìa khóa, cảm ơn khách, bấm “Trả phòng”.');

        // The first open step is the one to work on now.
        $next = null;
        foreach ($steps as $i => $step) {
            if ($step['state'] === self::TODO || $step['state'] === self::CURRENT) {
                $steps[$i]['state'] = self::CURRENT;
                $next = $step['key'];
                break;
            }
        }

        return ['steps' => $steps, 'money' => $folio ? $this->money($r, $folio) : null, 'next' => $next];
    }

    /** @return array<string, mixed> */
    private function money(Reservation $r, Folio $folio): array
    {
        $r->load(['payments' => fn ($q) => $q->with('recordedBy:id,name')->latest('id')]);

        return [
            'room' => $folio->roomTotal,
            'charges' => $folio->chargesTotal,
            'discounts' => $folio->discountsTotal,
            'orders' => $folio->ordersTotal,
            'total' => $folio->total,
            'paid' => $folio->paid,
            'balance' => $folio->balance,
            'status' => $folio->status,
            // Money actually received; a pending "pay at the branch" record is only the chosen method, not money.
            'payments' => $r->payments->filter(fn ($p) => in_array($p->status, PaymentStatus::capturedCases(), true))->values(),
            'pendingTransfers' => $r->payments->filter(fn ($p) => $p->status === PaymentStatus::Pending && in_array($p->method, PaymentMethod::transferMethods(), true))->values(),
        ];
    }

    private function handoverProgress(RoomHandover $h): string
    {
        $checked = $h->items->filter->isChecked()->count();

        return match ($h->status) {
            HandoverStatus::Draft => "Đang kiểm kê: {$checked}/{$h->items->count()} mục. Kiểm xong bấm “Khóa & mời khách ký”.",
            HandoverStatus::AwaitingSignatures => $h->signatures->isEmpty() && ! $h->customer_refused && ! $h->customer_absent
                ? 'Chờ khách xem và ký (trên máy quầy hoặc quét QR).'
                : 'Khách đã xác nhận — nhân viên ký để hoàn tất.',
            HandoverStatus::Completed => 'Biên bản đã ký đủ.',
            HandoverStatus::Disputed => 'Biên bản đã đóng, khách không ký / không đồng ý.',
        };
    }

    private function positive(Money $m): Money
    {
        return $m->isNegative() ? Money::zero($m->currency) : $m;
    }

    /** @return array{key: string, title: string, state: string, detail: string} */
    private function step(string $key, string $title, string $state, string $detail): array
    {
        return compact('key', 'title', 'state', 'detail');
    }
}
