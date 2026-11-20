<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Enums\Handover\ItemCondition;
use App\Enums\User\Permission;
use App\Exceptions\Domain\DomainException;
use App\Models\RoomHandover;
use App\Models\RoomHandoverItem;
use App\Models\User;
use App\Services\Handover\HandoverService;
use App\Support\VietQr;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Staff side of a handover: inspect each item (quantity, condition, note,
 * photos), freeze it for signature, hand the device to the guest or show
 * a QR link, then sign as staff. All rules live in HandoverService.
 */
#[Layout('components.layouts.staff', ['title' => 'Biên bản bàn giao'])]
final class HandoverChecklist extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $handoverId;

    /** @var array<int, string> */
    public array $notes = [];

    public ?TemporaryUploadedFile $upload = null;

    public ?int $uploadItem = null;

    public ?string $signingUrl = null;

    public string $refusal = '';

    public string $absentNote = '';

    public ?string $flash = null;

    public ?string $failure = null;

    public function mount(RoomHandover $handover): void
    {
        abort_unless($this->user()->hasPermission(Permission::ReservationsView) && $this->user()->canAccessBranch($handover->branch_id), 404);
        $this->handoverId = $handover->id;
        $this->notes = $handover->items()->pluck('notes', 'id')->map(fn ($n) => (string) $n)->all();
    }

    public function setCondition(int $itemId, string $condition, HandoverService $svc): void
    {
        $this->run(function () use ($itemId, $condition, $svc): void {
            $item = $this->item($itemId);
            $cond = ItemCondition::from($condition);
            $qty = $cond === ItemCondition::Missing ? 0 : ($item->actual_quantity ?? $item->expected_quantity);
            $svc->recordItem($this->user(), $item, $cond === ItemCondition::NotApplicable ? null : $qty, $cond, null);
        });
    }

    public function setQuantity(int $itemId, int $quantity, HandoverService $svc): void
    {
        $this->run(function () use ($itemId, $quantity, $svc): void {
            $item = $this->item($itemId);
            $svc->recordItem($this->user(), $item, max(0, $quantity), $item->condition ?? ItemCondition::Good, null);
        });
    }

    /** Mark every unchecked item as present and in the expected condition (fast path, then adjust exceptions). */
    public function markRestGood(HandoverService $svc): void
    {
        $this->run(function () use ($svc): void {
            foreach ($this->handover()->items()->whereNull('condition')->get() as $item) {
                $svc->recordItem($this->user(), $item, $item->expected_quantity, ItemCondition::Good, null);
            }
        });
    }

    public function saveNote(int $itemId, HandoverService $svc): void
    {
        $this->run(function () use ($itemId, $svc): void {
            $item = $this->item($itemId);
            $svc->recordItem($this->user(), $item, $item->actual_quantity, $item->condition, (string) ($this->notes[$itemId] ?? ''));
        });
    }

    public function updatedUpload(HandoverService $svc): void
    {
        $this->validate(['upload' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:6144']], [], ['upload' => 'ảnh']);
        $this->run(fn () => $svc->addPhoto($this->user(), $this->item((int) $this->uploadItem), $this->upload));
        $this->reset('upload', 'uploadItem');
    }

    public function lock(HandoverService $svc): void
    {
        $this->run(function () use ($svc): void {
            $svc->lock($this->user(), $this->handover());
            $this->flash = 'Đã khóa nội dung. Mời khách kiểm tra và ký.';
        });
    }

    public function reopen(HandoverService $svc): void
    {
        $this->run(function () use ($svc): void {
            $svc->reopen($this->user(), $this->handover());
            $this->signingUrl = null;
            $this->flash = 'Đã mở lại để chỉnh sửa (phiên bản mới).';
        });
    }

    public function issueLink(HandoverService $svc): void
    {
        $this->run(fn () => $this->signingUrl = $svc->issueSigningLink($this->user(), $this->handover()));
    }

    public function recordRefusal(HandoverService $svc): void
    {
        $this->run(function () use ($svc): void {
            $svc->recordRefusal($this->handover(), $this->refusal, $this->user());
            $this->refusal = '';
            $this->flash = 'Đã ghi nhận ý kiến của khách.';
        });
    }

    public function markAbsent(HandoverService $svc): void
    {
        $this->run(function () use ($svc): void {
            $svc->markCustomerAbsent($this->user(), $this->handover(), $this->absentNote);
            $this->flash = 'Đã ghi nhận khách vắng mặt.';
        });
    }

    public function signStaff(string $dataUrl, HandoverService $svc): void
    {
        $this->run(function () use ($dataUrl, $svc): void {
            $result = $svc->signAsStaff($this->user(), $this->handover(), $dataUrl, ['ip' => request()->ip(), 'agent' => request()->userAgent()]);
            $handover = $result['handover'];
            session()->flash('status', $result['notice'] ?? ($handover->type->value === 'check_in' ? 'Biên bản đã ký. Khách đã nhận phòng.' : 'Biên bản đã ký. Khách đã trả phòng.'));
            $this->redirectRoute('staff.reservations.show', $handover->reservation);
        });
    }

    public function render(HandoverService $svc): View
    {
        $handover = $this->handover()->load(['items', 'signatures', 'incidents', 'reservation.branch:id,name,timezone', 'reservation.accommodationType:id,name', 'createdBy:id,name']);
        $items = $handover->items;

        return view('livewire.staff.handover-checklist', [
            'handover' => $handover,
            'r' => $handover->reservation,
            'groups' => $items->groupBy(fn (RoomHandoverItem $i) => $i->unit_name ?? 'Chỗ ở'),
            'checked' => $items->filter->isChecked()->count(),
            'requiredLeft' => $items->filter(fn ($i) => $i->is_required && ! $i->isChecked())->count(),
            'conditions' => ItemCondition::cases(),
            'qr' => $this->signingUrl ? VietQr::svg($this->signingUrl) : null,
            'verified' => $handover->document_hash ? $svc->verify($handover) : null,
            'canResolve' => $this->user()->hasPermission(Permission::HandoverResolve),
            'canOperate' => $this->user()->hasPermission(Permission::ReservationsCheckIn),
        ])->title($handover->type->getLabel().' · '.$handover->reservation->code);
    }

    private function run(\Closure $action): void
    {
        $this->flash = $this->failure = null;

        try {
            $action();
        } catch (DomainException|AuthorizationException|\ValueError $e) {
            $this->failure = $e instanceof \ValueError ? 'Giá trị không hợp lệ.' : __($e->getMessage());
        }
    }

    private function item(int $id): RoomHandoverItem
    {
        return RoomHandoverItem::query()->where('room_handover_id', $this->handoverId)->findOrFail($id);
    }

    private function handover(): RoomHandover
    {
        $handover = RoomHandover::query()->findOrFail($this->handoverId);
        abort_unless($this->user()->canAccessBranch($handover->branch_id), 404);

        return $handover;
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
