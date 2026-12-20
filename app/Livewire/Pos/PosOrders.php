<?php

declare(strict_types=1);

namespace App\Livewire\Pos;

use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Enums\User\Permission;
use App\Exceptions\Domain\DomainException;
use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use App\Services\Inventory\FoodInventory;
use App\Services\Inventory\OrderRecipeDetails;
use App\Services\Pos\PosOrderService;
use App\Support\BranchScope;
use App\Support\StaffBranch;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/** POS order history: recent / in progress / completed / cancelled, detail, reprint, cancel. */
#[Layout('components.layouts.staff', ['title' => 'Đơn hàng'])]
final class PosOrders extends Component
{
    use WithFileUploads;
    use WithPagination;

    #[Locked]
    public int $branchId;

    #[Url]
    public string $tab = 'open';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $date = '';

    #[Url]
    public ?int $staff = null;

    #[Url]
    public string $channel = '';

    #[Url(as: 'order')]
    public ?string $selected = null;

    public string $cancelReason = '';

    /** Only asked when the order already issued ingredients: yes = made and thrown away, no = unused. */
    public string $cancelPrepared = 'yes';

    public bool $showRecipe = false;

    public function updatedSelected(): void
    {
        $this->showRecipe = false;
    }

    /** Transfer screenshot for confirming a pending VietQR payment. */
    public ?TemporaryUploadedFile $proof = null;

    public ?string $flash = null;

    public ?string $failure = null;

    public function mount(PosOrderService $pos): void
    {
        $branch = StaffBranch::current($this->user());
        $pos->authorize($this->user(), $branch);
        $this->branchId = $branch->id;

        if (! in_array($this->tab, ['recent', 'open', 'completed', 'cancelled'], true)) {
            $this->tab = 'open';
        }
    }

    public function updating(string $name): void
    {
        if (in_array($name, ['tab', 'search', 'date', 'staff', 'channel'], true)) {
            $this->resetPage();
        }
    }

    public function select(string $code): void
    {
        $this->selected = $code;
        $this->showRecipe = false;
        $this->reset('proof');
        $this->cancelReason = '';
        $this->flash = $this->failure = null;
    }

    public function advance(PosOrderService $pos): void
    {
        $this->act(fn (Order $o) => $pos->advance($this->user(), $o), 'Đã cập nhật trạng thái.');
    }

    public function confirmTransfer(PosOrderService $pos): void
    {
        $this->act(function (Order $order) use ($pos): void {
            $hasCustomerProof = $pos->pendingTransferHasCustomerProof($order);
            $this->validate(['proof' => [$hasCustomerProof ? 'nullable' : 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192']],
                ['proof.required' => 'Vui lòng tải lên ảnh chụp giao dịch chuyển khoản.'], ['proof' => 'ảnh giao dịch']);
            $pos->confirmTransfer($this->user(), $order, $hasCustomerProof ? null : $this->proof);
        }, 'Đã xác nhận nhận chuyển khoản.');
        $this->reset('proof');
    }

    public function confirmQrCash(PosOrderService $pos): void
    {
        $this->act(fn (Order $order) => $pos->confirmQrCash($this->user(), $order), 'Đã ghi nhận tiền mặt.');
    }

    public function cancel(PosOrderService $pos): void
    {
        $this->validate(['cancelReason' => ['required', 'string', 'max:255']], [], ['cancelReason' => 'lý do hủy']);
        $this->act(fn (Order $o) => $pos->cancel($this->user(), $o, $this->cancelReason, $this->cancelPrepared !== 'no'), 'Đã hủy đơn.');
        $this->cancelReason = '';
        $this->cancelPrepared = 'yes';
    }

    public function render(PosOrderService $pos): View
    {
        $user = $this->user();
        $branch = $this->branch();

        $orders = $pos->historyQuery(
            $user, $branch,
            $this->tab, $this->search ?: null, $this->date ?: null, $this->staff,
            OrderChannel::tryFrom($this->channel),
        )->when($this->channel === 'qr', fn ($query) => $query->whereNotNull('qr_service_location_id'))->paginate(20);

        $detail = $this->selected
            ? Order::query()->where('branch_id', $branch->id)->where('code', $this->selected)
                ->with(['items.modifiers', 'payments.recordedBy:id,name', 'createdBy:id,name', 'reservation:id,code,guest_name'])->first()
            : null;

        return view('livewire.pos.pos-orders', [
            'branch' => $branch,
            'orders' => $orders,
            'detail' => $detail,
            'recipeDetails' => $detail && $this->showRecipe ? app(OrderRecipeDetails::class)->for($detail) : collect(),
            'staffOptions' => User::query()->whereHas('branches', fn ($q) => $q->whereKey($branch->id))->orderBy('name')->pluck('name', 'id'),
            'canCancelPaid' => $user->hasPermission(Permission::RefundsCreate),
            'canConfirmTransfer' => $user->hasPermission(Permission::PaymentsCollectDesk) || $user->hasPermission(Permission::PaymentsRecordOffline),
            'proofOptional' => $detail !== null && $pos->pendingTransferHasCustomerProof($detail),
            'pendingTransfer' => $detail?->payments->first(fn ($p) => $p->status === PaymentStatus::Pending && $p->method === PaymentMethod::VietQr),
            'pendingQrCash' => $detail?->qr_service_location_id !== null && $user->hasPermission(Permission::PaymentsCollectDesk)
                ? $detail->payments->first(fn ($p) => $p->status === PaymentStatus::Pending && $p->method === PaymentMethod::Cash)
                : null,
            'isPaid' => $detail !== null && $detail->payments->contains(fn ($p) => in_array($p->status, PaymentStatus::capturedCases(), true)),
            'canCancel' => $detail !== null && $detail->status->canTransitionTo(OrderStatus::Cancelled),
            'cancelAsksPrepared' => $detail !== null && app(FoodInventory::class)->wasIssued($detail),
        ]);
    }

    private function act(\Closure $action, string $message): void
    {
        $this->flash = $this->failure = null;
        $order = $this->selected ? Order::query()->where('branch_id', $this->branch()->id)->where('code', $this->selected)->first() : null;

        if ($order === null) {
            return;
        }

        try {
            $action($order);
            $this->flash = $message;
        } catch (DomainException|AuthorizationException $e) {
            $this->failure = __($e->getMessage());
        }
    }

    private function branch(): Branch
    {
        return BranchScope::resolve($this->user(), $this->branchId);
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
