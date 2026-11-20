<?php

declare(strict_types=1);

namespace App\Services\Handover;

use App\Enums\Handover\HandoverStatus;
use App\Enums\Handover\HandoverType;
use App\Enums\Handover\IncidentKind;
use App\Enums\Handover\IncidentStatus;
use App\Enums\Handover\ItemCondition;
use App\Enums\Handover\SignatureMethod;
use App\Enums\Handover\SignerRole;
use App\Enums\Reservation\ReservationStatus;
use App\Enums\User\Permission;
use App\Exceptions\Domain\DomainException;
use App\Exceptions\Domain\InvalidAssignment;
use App\Exceptions\Domain\InvalidStateTransition;
use App\Models\AccommodationUnit;
use App\Models\InventoryTemplate;
use App\Models\Reservation;
use App\Models\RoomHandover;
use App\Models\RoomHandoverItem;
use App\Models\RoomHandoverSignature;
use App\Models\RoomInspectionIncident;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Reservation\ReservationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Digital room handover: inventory snapshot at check-in, re-inspection at
 * check-out compared with the *signed* check-in snapshot, guest and staff
 * signatures, immutable signed documents. Reservation state changes go
 * through ReservationService only.
 *
 * Document integrity: when sent for signature the content is frozen and its
 * SHA-256 (document_hash) recorded; every signature stores the hash it
 * accepted. Editing is possible only by reopening an unsigned document,
 * which bumps the version and invalidates any signing link.
 */
final class HandoverService
{
    private const DISK = 'local'; // private

    public function __construct(
        private readonly ReservationService $reservations,
        private readonly HandoverPdf $pdf,
        private readonly AuditLogger $audit,
    ) {}

    // ------------------------------------------------------------------ start

    /** Idempotent: returns the existing check-in handover of the reservation. */
    public function startCheckIn(User $staff, Reservation $reservation): RoomHandover
    {
        $this->authorizeStaff($staff, $reservation->branch_id);

        if ($existing = $this->existing($reservation, HandoverType::CheckIn)) {
            return $existing;
        }

        $reservation = $this->reservations->prepareForCheckIn($staff, $reservation);
        $sets = $this->templatesFor($reservation);

        if ($sets->isEmpty()) {
            throw new InvalidAssignment('Chưa có mẫu kiểm kê tài sản cho chỗ ở này. Quản lý chi nhánh cần tạo mẫu trước.');
        }

        return $this->create($staff, $reservation, HandoverType::CheckIn, null, function (RoomHandover $handover) use ($sets): void {
            $order = 0;
            foreach ($sets as $set) {
                /** @var AccommodationUnit|null $unit */
                $unit = $set['unit'];
                foreach ($set['template']->items as $templateItem) {
                    $item = new RoomHandoverItem;
                    $item->forceFill([
                        'room_handover_id' => $handover->id,
                        'accommodation_unit_id' => $unit?->id,
                        'unit_name' => $unit?->name,
                        'name' => $templateItem->name,
                        'category' => $templateItem->category,
                        'unit' => $templateItem->unit,
                        'is_required' => $templateItem->is_required,
                        'expected_quantity' => $templateItem->standard_quantity,
                        'expected_condition' => $templateItem->expected_condition,
                        'sort_order' => $order++,
                    ])->save();
                }
            }
        }, $sets->first()['template']->terms);
    }

    /** Idempotent. Copies the signed check-in snapshot (never the template, which may have changed). */
    public function startCheckOut(User $staff, Reservation $reservation): RoomHandover
    {
        $this->authorizeStaff($staff, $reservation->branch_id);

        if ($existing = $this->existing($reservation, HandoverType::CheckOut)) {
            return $existing;
        }

        if ($reservation->status !== ReservationStatus::CheckedIn) {
            throw new InvalidStateTransition('Chỉ kiểm tra trả phòng cho khách đang lưu trú.');
        }

        $checkIn = RoomHandover::query()->with('items')->where('reservation_id', $reservation->id)
            ->where('type', HandoverType::CheckIn)->where('status', HandoverStatus::Completed)->first()
            ?? throw new InvalidAssignment('Đặt chỗ này không có biên bản nhận phòng đã ký để đối chiếu.');

        return $this->create($staff, $reservation, HandoverType::CheckOut, $checkIn, function (RoomHandover $handover) use ($checkIn): void {
            foreach ($checkIn->items as $source) {
                $item = new RoomHandoverItem;
                $item->forceFill([
                    'room_handover_id' => $handover->id,
                    'accommodation_unit_id' => $source->accommodation_unit_id,
                    'unit_name' => $source->unit_name,
                    'source_item_id' => $source->id,
                    'name' => $source->name,
                    'category' => $source->category,
                    'unit' => $source->unit,
                    'is_required' => $source->is_required,
                    'expected_quantity' => $source->actual_quantity ?? 0,
                    'expected_condition' => $source->condition,
                    'sort_order' => $source->sort_order,
                ])->save();
            }
        }, $checkIn->terms);
    }

    // ------------------------------------------------------------- inspection

    public function recordItem(User $staff, RoomHandoverItem $item, ?int $quantity, ?ItemCondition $condition, ?string $notes): RoomHandoverItem
    {
        return $this->mutateDraft($staff, $item->room_handover_id, function () use ($staff, $item, $quantity, $condition, $notes): RoomHandoverItem {
            $item = RoomHandoverItem::query()->findOrFail($item->id);

            if ($quantity !== null && ($quantity < 0 || $quantity > 999)) {
                throw new InvalidAssignment('Số lượng không hợp lệ.');
            }

            $item->forceFill([
                'actual_quantity' => $condition === ItemCondition::Missing ? 0 : $quantity,
                'condition' => $condition,
                'notes' => $notes !== null ? (mb_substr(trim($notes), 0, 255) ?: null) : $item->notes,
                'checked_at' => $condition !== null ? now() : null,
                'checked_by' => $condition !== null ? $staff->id : null,
            ])->save();

            return $item;
        });
    }

    public function addPhoto(User $staff, RoomHandoverItem $item, UploadedFile $file): RoomHandoverItem
    {
        if (! in_array($file->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true) || $file->getSize() > 6 * 1024 * 1024) {
            throw new InvalidAssignment('Ảnh phải là JPG/PNG/WebP, tối đa 6 MB.');
        }

        return $this->mutateDraft($staff, $item->room_handover_id, function (RoomHandover $handover) use ($item, $file): RoomHandoverItem {
            $item = RoomHandoverItem::query()->findOrFail($item->id);
            $paths = $item->photo_paths ?? [];

            if (count($paths) >= (int) config('campe.handover.max_photos_per_item')) {
                throw new InvalidAssignment('Đã đủ số ảnh tối đa cho mục này.');
            }

            $paths[] = $file->store("handovers/{$handover->uuid}/items", self::DISK);
            $item->forceFill(['photo_paths' => $paths])->save();

            return $item;
        });
    }

    /** Freeze the content and send it for signature. Check-out: findings become incidents. */
    public function lock(User $staff, RoomHandover $handover): RoomHandover
    {
        $this->authorizeStaff($staff, $handover->branch_id);

        return DB::transaction(function () use ($staff, $handover): RoomHandover {
            $handover = $this->locked($handover);
            $this->assertTransition($handover, HandoverStatus::AwaitingSignatures);

            $missing = $handover->items->filter(fn (RoomHandoverItem $i) => $i->is_required && ! $i->isChecked());
            if ($missing->isNotEmpty()) {
                throw new InvalidAssignment('Còn '.$missing->count().' mục bắt buộc chưa kiểm tra: '.$missing->take(3)->pluck('name')->join(', ').'.');
            }

            if ($handover->type === HandoverType::CheckOut) {
                $this->openIncidents($staff, $handover);
            }

            $handover->forceFill([
                'status' => HandoverStatus::AwaitingSignatures,
                'document_hash' => $this->hash($handover),
                'locked_at' => now(),
            ])->save();

            $this->audit->log('handover.locked', $handover, ['version' => $handover->version, 'hash' => $handover->document_hash], $staff);

            return $handover;
        });
    }

    /** Back to editing — only while nobody has signed. Any signing link stops working. */
    public function reopen(User $staff, RoomHandover $handover): RoomHandover
    {
        $this->authorizeStaff($staff, $handover->branch_id);

        return DB::transaction(function () use ($staff, $handover): RoomHandover {
            $handover = $this->locked($handover);
            $this->assertTransition($handover, HandoverStatus::Draft);

            if ($handover->signatures()->exists()) {
                throw new InvalidStateTransition('Biên bản đã có chữ ký, không thể mở lại để sửa.');
            }

            $handover->incidents()->where('status', IncidentStatus::Open)->delete();
            $handover->forceFill([
                'status' => HandoverStatus::Draft,
                'version' => $handover->version + 1,
                'document_hash' => null,
                'locked_at' => null,
                'signing_token_hash' => null,
                'signing_token_version' => null,
                'signing_expires_at' => null,
            ])->save();

            $this->audit->log('handover.reopened', $handover, ['version' => $handover->version], $staff);

            return $handover;
        });
    }

    // -------------------------------------------------------------- signing

    /** An expiring, single-use link (shown as a QR) for the guest to sign on their own phone. */
    public function issueSigningLink(User $staff, RoomHandover $handover): string
    {
        $this->authorizeStaff($staff, $handover->branch_id);

        return DB::transaction(function () use ($staff, $handover): string {
            $handover = $this->locked($handover);

            if ($handover->status !== HandoverStatus::AwaitingSignatures || $handover->signatureFor(SignerRole::Customer) !== null) {
                throw new InvalidStateTransition('Biên bản không ở trạng thái chờ khách ký.');
            }

            $token = Str::random(48);
            $expires = now()->addMinutes((int) config('campe.handover.signing_link_minutes'));
            $handover->forceFill([
                'signing_token_hash' => hash('sha256', $token),
                'signing_token_version' => $handover->version,
                'signing_expires_at' => $expires,
            ])->save();

            $this->audit->log('handover.signing_link_issued', $handover, ['expires_at' => $expires->toIso8601String()], $staff);

            return URL::temporarySignedRoute('handover.sign', $expires, ['handover' => $handover->uuid, 'token' => $token]);
        });
    }

    /** Validates a guest signing link: right document, right version, not used, not expired. */
    public function tokenIsValid(RoomHandover $handover, ?string $token): bool
    {
        return $token !== null
            && $handover->signing_token_hash !== null
            && hash_equals($handover->signing_token_hash, hash('sha256', $token))
            && $handover->signing_token_version === $handover->version
            && $handover->signing_expires_at?->isFuture()
            && $handover->status === HandoverStatus::AwaitingSignatures;
    }

    /**
     * Guest signature. Either in person on the staff device (staff vouch that
     * they checked an identity document) or through a valid signing link.
     *
     * @param  array{ip?: string|null, agent?: string|null}  $context
     */
    public function signAsCustomer(RoomHandover $handover, string $pngDataUrl, string $name, ?User $staff = null, bool $identityChecked = false, ?string $token = null, array $context = []): RoomHandover
    {
        if ($staff !== null) {
            $this->authorizeStaff($staff, $handover->branch_id);
            if (! $identityChecked) {
                throw new InvalidAssignment('Vui lòng xác nhận đã đối chiếu giấy tờ tùy thân của khách.');
            }
            $method = SignatureMethod::InPerson;
        } elseif ($this->tokenIsValid($handover, $token)) {
            $method = SignatureMethod::SigningLink;
        } else {
            throw new AuthorizationException('Liên kết ký đã hết hạn hoặc không hợp lệ.');
        }

        $handover = $this->addSignature($handover, SignerRole::Customer, $pngDataUrl, $name, $method, $staff, $context, $token);

        DB::transaction(function () use ($handover): void {
            $handover->incidents()->where('status', IncidentStatus::Open)->update(['status' => IncidentStatus::Acknowledged]);
        });

        return $handover;
    }

    /** Guest disagrees (check-out). Their comment is kept; findings become disputed. No signature is faked. */
    public function recordRefusal(RoomHandover $handover, string $comment, ?User $staff = null, ?string $token = null): RoomHandover
    {
        if ($staff !== null) {
            $this->authorizeStaff($staff, $handover->branch_id);
        } elseif (! $this->tokenIsValid($handover, $token)) {
            throw new AuthorizationException('Liên kết ký đã hết hạn hoặc không hợp lệ.');
        }

        $comment = trim($comment);
        if ($comment === '') {
            throw new InvalidAssignment('Vui lòng ghi ý kiến của khách.');
        }

        return DB::transaction(function () use ($handover, $comment, $staff): RoomHandover {
            $handover = $this->locked($handover);
            $this->assertAwaitingCustomer($handover);

            if ($handover->type === HandoverType::CheckIn) {
                // On arrival a disagreement means the checklist is wrong: keep the note; staff reopen and correct it.
                $handover->forceFill(['customer_comment' => mb_substr($comment, 0, 2000), 'signing_token_hash' => null])->save();
                $this->audit->log('handover.customer_objected', $handover, ['comment' => mb_substr($comment, 0, 255)], $staff);

                return $handover;
            }

            $handover->forceFill(['customer_refused' => true, 'customer_comment' => mb_substr($comment, 0, 2000), 'signing_token_hash' => null])->save();
            $handover->incidents()->whereIn('status', [IncidentStatus::Open, IncidentStatus::Acknowledged])
                ->update(['status' => IncidentStatus::Disputed, 'customer_comment' => mb_substr($comment, 0, 2000)]);
            $this->audit->log('handover.customer_refused', $handover, ['comment' => mb_substr($comment, 0, 255)], $staff);

            return $handover;
        });
    }

    /** The guest left before the inspection (check-out only). Manager decision, audited. */
    public function markCustomerAbsent(User $manager, RoomHandover $handover, string $note): RoomHandover
    {
        $this->authorizeResolver($manager, $handover->branch_id);

        if (trim($note) === '') {
            throw new InvalidAssignment('Vui lòng ghi chú lý do.');
        }

        return DB::transaction(function () use ($manager, $handover, $note): RoomHandover {
            $handover = $this->locked($handover);
            $this->assertAwaitingCustomer($handover);

            if ($handover->type !== HandoverType::CheckOut) {
                throw new InvalidStateTransition('Chỉ áp dụng khi trả phòng.');
            }

            $handover->forceFill(['customer_absent' => true, 'customer_comment' => '[Khách vắng mặt] '.mb_substr(trim($note), 0, 1900), 'signing_token_hash' => null])->save();
            $this->audit->log('handover.customer_absent', $handover, ['note' => mb_substr($note, 0, 255)], $manager);

            return $handover;
        });
    }

    /**
     * Staff signature — always last. Completes the document, stores the PDF
     * and then asks ReservationService to check the guest in or out.
     *
     * @param  array{ip?: string|null, agent?: string|null}  $context
     * @return array{handover: RoomHandover, notice: string|null}
     */
    public function signAsStaff(User $staff, RoomHandover $handover, string $pngDataUrl, array $context = []): array
    {
        $this->authorizeStaff($staff, $handover->branch_id);

        $fresh = RoomHandover::query()->findOrFail($handover->id);
        if ($fresh->signatures()->where('signer_role', SignerRole::Customer)->doesntExist() && ! ($fresh->type === HandoverType::CheckOut && ($fresh->customer_refused || $fresh->customer_absent))) {
            throw new InvalidStateTransition('Khách cần ký (hoặc ghi nhận ý kiến) trước khi nhân viên ký.');
        }

        $handover = $this->addSignature($handover, SignerRole::Staff, $pngDataUrl, $staff->name, SignatureMethod::StaffAccount, $staff, $context);
        $handover = $this->complete($staff, $handover);

        return ['handover' => $handover, 'notice' => $this->applyToReservation($staff, $handover)];
    }

    /** Recompute the hash: false means the stored content no longer matches what was signed. */
    public function verify(RoomHandover $handover): bool
    {
        if ($handover->document_hash === null) {
            return false;
        }

        $handover->loadMissing(['items', 'signatures']);

        return hash_equals($handover->document_hash, $this->hash($handover))
            && $handover->signatures->every(fn (RoomHandoverSignature $s) => hash_equals($handover->document_hash, $s->document_hash));
    }

    /** Try the reservation transition again after a blocker was fixed (e.g. folio paid). */
    public function applyToReservation(User $staff, RoomHandover $handover): ?string
    {
        $reservation = Reservation::query()->findOrFail($handover->reservation_id);

        try {
            if ($handover->type === HandoverType::CheckIn && $handover->status === HandoverStatus::Completed && $reservation->status === ReservationStatus::Confirmed) {
                $this->reservations->checkIn($staff, $reservation);

                return null;
            }

            if ($handover->type === HandoverType::CheckOut && $handover->status->isFinal() && $reservation->status === ReservationStatus::CheckedIn) {
                if ($handover->incidents()->whereIn('status', [IncidentStatus::Open, IncidentStatus::Acknowledged, IncidentStatus::Disputed])->exists()) {
                    return 'Có bất thường chờ quản lý xử lý. Bấm “Trả phòng” khi đã xử lý xong (phí bồi thường chỉ ghi được trước khi trả phòng).';
                }

                $this->reservations->checkOut($staff, $reservation);
            }
        } catch (DomainException $e) {
            return __($e->getMessage());
        }

        return null;
    }

    /** Whether a check-in handover is expected (an active template covers this stay). */
    public function hasTemplateFor(Reservation $reservation): bool
    {
        $unitIds = $reservation->units()->pluck('accommodation_units.id');

        return InventoryTemplate::query()->active()->where('branch_id', $reservation->branch_id)
            ->whereHas('items')
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereNull('accommodation_unit_id')->where('accommodation_type_id', $reservation->accommodation_type_id))
                ->orWhereIn('accommodation_unit_id', $unitIds))
            ->exists();
    }

    // ------------------------------------------------------------ internals

    private function existing(Reservation $reservation, HandoverType $type): ?RoomHandover
    {
        return RoomHandover::query()->where('reservation_id', $reservation->id)->where('type', $type)->first();
    }

    private function create(User $staff, Reservation $reservation, HandoverType $type, ?RoomHandover $checkIn, \Closure $items, ?string $terms): RoomHandover
    {
        try {
            return DB::transaction(function () use ($staff, $reservation, $type, $checkIn, $items, $terms): RoomHandover {
                $handover = new RoomHandover;
                $handover->forceFill([
                    'uuid' => (string) Str::uuid(),
                    'branch_id' => $reservation->branch_id,
                    'reservation_id' => $reservation->id,
                    'type' => $type,
                    'status' => HandoverStatus::Draft,
                    'check_in_handover_id' => $checkIn?->id,
                    'terms' => $terms ?: config('campe.handover.default_terms'),
                    'created_by' => $staff->id,
                ])->save();

                $items($handover);
                $this->audit->log('handover.started', $handover, ['type' => $type->value, 'reservation' => $reservation->code], $staff);

                return $handover;
            });
        } catch (UniqueConstraintViolationException) {
            return $this->existing($reservation, $type) ?? throw new InvalidStateTransition('Biên bản đang được tạo.');
        }
    }

    /**
     * Active template for each assigned unit: unit-specific first, else the
     * accommodation type's.
     *
     * @return Collection<int, array{unit: AccommodationUnit|null, template: InventoryTemplate}>
     */
    private function templatesFor(Reservation $reservation): Collection
    {
        $units = $reservation->units;
        $templates = InventoryTemplate::query()->active()->with('items')
            ->where('branch_id', $reservation->branch_id)
            ->where(fn ($q) => $q->whereIn('accommodation_unit_id', $units->pluck('id'))
                ->orWhere(fn ($q) => $q->whereNull('accommodation_unit_id')->where('accommodation_type_id', $reservation->accommodation_type_id)))
            ->latest('id')->get();

        return $units->map(function (AccommodationUnit $unit) use ($templates): ?array {
            $template = $templates->firstWhere('accommodation_unit_id', $unit->id)
                ?? $templates->first(fn (InventoryTemplate $t) => $t->accommodation_unit_id === null);

            return $template && $template->items->isNotEmpty() ? ['unit' => $unit, 'template' => $template] : null;
        })->filter()->values();
    }

    private function openIncidents(User $staff, RoomHandover $handover): void
    {
        $handover->incidents()->where('status', IncidentStatus::Open)->delete();

        foreach ($handover->items as $item) {
            if (! $item->differs()) {
                continue;
            }

            $kind = match (true) {
                $item->condition === ItemCondition::Missing || $item->actual_quantity === 0 => IncidentKind::Missing,
                $item->condition->isProblem() => IncidentKind::Damaged,
                default => IncidentKind::QuantityMismatch,
            };

            $incident = new RoomInspectionIncident;
            $incident->forceFill([
                'branch_id' => $handover->branch_id,
                'reservation_id' => $handover->reservation_id,
                'room_handover_id' => $handover->id,
                'room_handover_item_id' => $item->id,
                'kind' => $kind,
                'status' => IncidentStatus::Open,
                'item_name' => trim(($item->unit_name ? $item->unit_name.' · ' : '').$item->name),
                'before_quantity' => $item->expected_quantity,
                'after_quantity' => $item->actual_quantity,
                'before_condition' => $item->expected_condition,
                'after_condition' => $item->condition,
                'staff_note' => $item->notes,
                'photo_paths' => $item->photo_paths,
                'reported_by' => $staff->id,
            ])->save();
        }
    }

    /** @param array{ip?: string|null, agent?: string|null} $context */
    private function addSignature(RoomHandover $handover, SignerRole $role, string $pngDataUrl, string $name, SignatureMethod $method, ?User $user, array $context, ?string $token = null): RoomHandover
    {
        $png = $this->decodeSignature($pngDataUrl);
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) {
            throw new InvalidAssignment('Vui lòng nhập họ tên người ký.');
        }

        try {
            return DB::transaction(function () use ($handover, $role, $png, $name, $method, $user, $context, $token): RoomHandover {
                $handover = $this->locked($handover);

                if ($handover->status !== HandoverStatus::AwaitingSignatures) {
                    throw new InvalidStateTransition('Biên bản không ở trạng thái chờ ký.');
                }

                if ($handover->signatureFor($role) !== null) {
                    throw new InvalidStateTransition($role === SignerRole::Customer ? 'Khách đã ký biên bản này.' : 'Nhân viên đã ký biên bản này.');
                }

                if ($token !== null && ! $this->tokenIsValid($handover, $token)) {
                    throw new AuthorizationException('Liên kết ký đã hết hạn hoặc đã được dùng.');
                }

                if (! hash_equals((string) $handover->document_hash, $this->hash($handover))) {
                    $this->audit->log('handover.integrity_failed', $handover, [], $user);
                    throw new InvalidStateTransition('Nội dung biên bản không khớp với bản đã khóa. Không thể ký.');
                }

                $path = "handovers/{$handover->uuid}/signature-{$role->value}-v{$handover->version}.png";
                Storage::disk(self::DISK)->put($path, $png);

                $signature = new RoomHandoverSignature;
                $signature->forceFill([
                    'room_handover_id' => $handover->id,
                    'signer_role' => $role,
                    'user_id' => $user?->id,
                    'signer_name' => $name,
                    'signature_path' => $path,
                    'signature_sha256' => hash('sha256', $png),
                    'document_hash' => $handover->document_hash,
                    'document_version' => $handover->version,
                    'method' => $method,
                    'ip_address' => isset($context['ip']) ? mb_substr((string) $context['ip'], 0, 45) : null,
                    'user_agent' => isset($context['agent']) ? mb_substr((string) $context['agent'], 0, 255) : null,
                    'signed_at' => now(),
                ])->save();

                if ($role === SignerRole::Customer) {
                    $handover->forceFill(['signing_token_hash' => null])->save(); // single use
                }

                $this->audit->log('handover.signed', $handover, ['role' => $role->value, 'method' => $method->value, 'version' => $handover->version], $user);

                return $handover->load('signatures');
            });
        } catch (UniqueConstraintViolationException) {
            throw new InvalidStateTransition('Biên bản đã được ký.');
        }
    }

    private function complete(User $staff, RoomHandover $handover): RoomHandover
    {
        return DB::transaction(function () use ($staff, $handover): RoomHandover {
            $handover = $this->locked($handover);
            $customerSigned = $handover->signatureFor(SignerRole::Customer) !== null;
            $to = $customerSigned ? HandoverStatus::Completed : HandoverStatus::Disputed;
            $this->assertTransition($handover, $to);

            $handover->forceFill(['status' => $to, 'completed_at' => now(), 'completed_by' => $staff->id])->save();

            $pdf = $this->pdf->render($handover->fresh(['reservation.branch', 'reservation.accommodationType', 'items', 'signatures', 'incidents', 'createdBy']));
            $path = "handovers/{$handover->uuid}/bien-ban-{$handover->type->value}-v{$handover->version}.pdf";
            Storage::disk(self::DISK)->put($path, $pdf);
            $handover->forceFill(['pdf_path' => $path, 'pdf_hash' => hash('sha256', $pdf)])->save();

            $this->audit->log('handover.completed', $handover, ['status' => $to->value, 'hash' => $handover->document_hash, 'pdf_hash' => $handover->pdf_hash], $staff);

            return $handover;
        });
    }

    private function decodeSignature(string $dataUrl): string
    {
        if (! str_starts_with($dataUrl, 'data:image/png;base64,') || strlen($dataUrl) > 600_000) {
            throw new InvalidAssignment('Chữ ký không hợp lệ.');
        }

        $png = base64_decode(substr($dataUrl, 22), true);
        $info = $png !== false ? @getimagesizefromstring($png) : false;

        if ($png === false || $info === false || $info[2] !== IMAGETYPE_PNG || $info[0] < 50 || $info[1] < 20) {
            throw new InvalidAssignment('Chữ ký không hợp lệ. Vui lòng ký lại.');
        }

        return $png;
    }

    /** SHA-256 over the frozen content: the reservation facts, terms and every item value. */
    private function hash(RoomHandover $handover): string
    {
        $handover->loadMissing(['reservation', 'items']);
        $r = $handover->reservation;

        $payload = [
            'uuid' => $handover->uuid,
            'type' => $handover->type->value,
            'version' => $handover->version,
            'reservation' => [$r->code, $r->branch_id, $r->check_in?->toDateString(), $r->check_out?->toDateString(), $r->guest_name],
            'terms' => $handover->terms,
            'items' => $handover->items->sortBy('id')->map(fn (RoomHandoverItem $i) => [
                $i->id, $i->unit_name, $i->name, $i->category, $i->unit, $i->is_required,
                $i->expected_quantity, $i->expected_condition?->value, $i->actual_quantity, $i->condition?->value,
                $i->notes, $i->photo_paths ?? [],
            ])->values()->all(),
        ];

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function locked(RoomHandover $handover): RoomHandover
    {
        return RoomHandover::query()->with(['items', 'signatures', 'reservation'])->lockForUpdate()->findOrFail($handover->id);
    }

    private function mutateDraft(User $staff, int $handoverId, \Closure $change): mixed
    {
        $handover = RoomHandover::query()->findOrFail($handoverId);
        $this->authorizeStaff($staff, $handover->branch_id);

        return DB::transaction(function () use ($handover, $change): mixed {
            $handover = RoomHandover::query()->lockForUpdate()->findOrFail($handover->id);

            if (! $handover->isEditable()) {
                throw new InvalidStateTransition('Biên bản đã khóa để ký, không thể sửa.');
            }

            return $change($handover);
        });
    }

    private function assertTransition(RoomHandover $handover, HandoverStatus $to): void
    {
        if (! $handover->status->canTransitionTo($to)) {
            throw InvalidStateTransition::between('handover', $handover->status, $to);
        }
    }

    private function assertAwaitingCustomer(RoomHandover $handover): void
    {
        if ($handover->status !== HandoverStatus::AwaitingSignatures || $handover->signatureFor(SignerRole::Customer) !== null
            || $handover->customer_refused || $handover->customer_absent) {
            throw new InvalidStateTransition('Biên bản không ở trạng thái chờ khách xác nhận.');
        }
    }

    private function authorizeStaff(User $user, int $branchId): void
    {
        if (! $user->hasPermission(Permission::ReservationsCheckIn) || ! $user->canAccessBranch($branchId)) {
            throw new AuthorizationException('Bạn không có quyền lập biên bản tại chi nhánh này.');
        }
    }

    private function authorizeResolver(User $user, int $branchId): void
    {
        if (! $user->hasPermission(Permission::HandoverResolve) || ! $user->canAccessBranch($branchId)) {
            throw new AuthorizationException('Cần quyền Quản lý chi nhánh để xử lý ngoại lệ biên bản.');
        }
    }
}
