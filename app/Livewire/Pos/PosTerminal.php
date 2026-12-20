<?php

declare(strict_types=1);

namespace App\Livewire\Pos;

use App\Data\CartLine;
use App\Data\PosSale;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Enums\User\Permission;
use App\Exceptions\Domain\DomainException;
use App\Exceptions\Domain\MenuItemUnavailable;
use App\Exceptions\Domain\PosPriceChanged;
use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use App\Services\Payment\PaymentService;
use App\Services\Pos\PosMenuService;
use App\Services\Pos\PosOrderService;
use App\Support\BranchScope;
use App\Support\Money;
use App\Support\StaffBranch;
use App\Support\VietQr;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The counter screen. The cart lives in the browser (Alpine) so adding an
 * item or changing a quantity never round-trips; every server call here is
 * renderless and the server reprices everything at checkout.
 */
#[Layout('components.layouts.staff-pos', ['title' => 'Bán hàng'])]
final class PosTerminal extends Component
{
    use WithFileUploads;

    private const DETAIL_LABELS = [
        'Bank' => 'Ngân hàng', 'Bank name' => 'Ngân hàng', 'Account name' => 'Chủ tài khoản',
        'Account number' => 'Số tài khoản', 'Amount' => 'Số tiền', 'Transfer content' => 'Nội dung CK',
    ];

    #[Locked]
    public int $branchId;

    /** Transfer screenshot for confirming a pending VietQR payment at the counter. */
    public ?TemporaryUploadedFile $proof = null;

    public function mount(PosOrderService $pos): void
    {
        $branch = StaffBranch::current($this->staff());
        $pos->authorize($this->staff(), $branch);
        $this->branchId = $branch->id;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $sale
     * @return array<string, mixed>
     */
    #[Renderless]
    public function checkout(array $lines, array $sale, PosOrderService $pos, PosMenuService $menu): array
    {
        $branch = $this->branch();

        try {
            $currency = (string) config('campe.currency');
            $method = PaymentMethod::from((string) ($sale['method'] ?? ''));
            $order = $pos->checkout($this->staff(), $branch, $this->cartLines($lines), new PosSale(
                type: OrderType::from((string) ($sale['type'] ?? '')),
                method: $method,
                idempotencyKey: Str::limit((string) ($sale['key'] ?? ''), 64, ''),
                expectedSubtotal: (int) ($sale['expected_subtotal'] ?? -1),
                location: $this->text($sale['location'] ?? null, 60),
                customerName: $this->text($sale['customer_name'] ?? null, 80),
                customerPhone: $this->text($sale['customer_phone'] ?? null, 20),
                notes: $this->text($sale['notes'] ?? null, 255),
                discount: ($d = (int) ($sale['discount'] ?? 0)) > 0 ? Money::of($d, $currency) : null,
                discountReason: $this->text($sale['discount_reason'] ?? null, 255),
                tendered: $method === PaymentMethod::Cash ? Money::of(max(0, (int) ($sale['tendered'] ?? 0)), $currency) : null,
                reservationId: isset($sale['reservation_id']) ? (int) $sale['reservation_id'] : null,
                promotionCode: $this->text($sale['promo_code'] ?? null, 32),
                expectedPromotionDiscount: isset($sale['promo_discount']) ? max(0, (int) $sale['promo_discount']) : null,
            ));

            return ['ok' => true, 'order' => $this->summary($order)];
        } catch (PosPriceChanged|MenuItemUnavailable $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'catalog' => $menu->catalog($branch)];
        } catch (DomainException|AuthorizationException $e) {
            return ['ok' => false, 'error' => __($e->getMessage())];
        } catch (\ValueError|\TypeError) {
            return ['ok' => false, 'error' => 'Dữ liệu đơn không hợp lệ.'];
        }
    }

    /**
     * Promotion preview for the current cart: automatic promotions plus the
     * typed code. The server applies it again (under lock) at checkout.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    #[Renderless]
    public function previewPromotion(array $lines, ?string $code, ?string $phone, ?int $reservationId, PosOrderService $pos): array
    {
        try {
            $quote = $pos->previewPromotion($this->staff(), $this->branch(), $this->cartLines($lines), $this->text($code, 32), $this->text($phone, 20), $reservationId);

            return [
                'ok' => $quote->codeError === null,
                'error' => $quote->codeError !== null ? __($quote->codeError) : null,
                'discount' => intdiv($quote->discount->minor, 100),
                'labels' => array_map(fn ($a) => ['name' => $a->label(), 'amount' => intdiv($a->amount->minor, 100)], $quote->applied),
            ];
        } catch (DomainException|AuthorizationException $e) {
            return ['ok' => false, 'error' => __($e->getMessage()), 'discount' => 0, 'labels' => []];
        } catch (\ValueError|\TypeError) {
            return ['ok' => false, 'error' => 'Dữ liệu đơn không hợp lệ.', 'discount' => 0, 'labels' => []];
        }
    }

    /** Polled only while a VietQR code is on screen. @return array<string, mixed> */
    #[Renderless]
    public function orderStatus(string $code): array
    {
        return $this->summary($this->order($code));
    }

    /** @return array<string, mixed> */
    #[Renderless]
    public function confirmTransfer(string $code, PosOrderService $pos): array
    {
        try {
            $order = $this->order($code);
            $hasCustomerProof = $pos->pendingTransferHasCustomerProof($order);
            $this->validate(['proof' => [$hasCustomerProof ? 'nullable' : 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192']],
                ['proof.required' => 'Vui lòng tải lên ảnh chụp giao dịch chuyển khoản.'], ['proof' => 'ảnh giao dịch']);
            $order = $pos->confirmTransfer($this->staff(), $order, $hasCustomerProof ? null : $this->proof);
            $this->reset('proof');

            return ['ok' => true, 'order' => $this->summary($order)];
        } catch (ValidationException $e) {
            return ['ok' => false, 'error' => $e->validator->errors()->first()];
        } catch (DomainException|AuthorizationException $e) {
            return ['ok' => false, 'error' => __($e->getMessage())];
        }
    }

    /** @return array<string, mixed> */
    #[Renderless]
    public function cancelUnpaid(string $code, PosOrderService $pos): array
    {
        try {
            return ['ok' => true, 'order' => $this->summary($pos->cancel($this->staff(), $this->order($code), 'Khách không chuyển khoản'))];
        } catch (DomainException|AuthorizationException $e) {
            return ['ok' => false, 'error' => __($e->getMessage())];
        }
    }

    /** Loaded on demand when "charge to stay" is picked. @return list<array<string, mixed>> */
    #[Renderless]
    public function stays(PosOrderService $pos): array
    {
        return $pos->inHouseStays($this->staff(), $this->branch())->map(fn ($r) => [
            'id' => $r->id,
            'code' => $r->code,
            'name' => $r->guest_name,
            'units' => $r->units->pluck('name')->join(', '),
        ])->all();
    }

    /** @return array<string, mixed> */
    #[Renderless]
    public function refreshMenu(PosMenuService $menu): array
    {
        return $menu->catalog($this->branch());
    }

    public function render(PosMenuService $menu, PosOrderService $pos): View
    {
        $staff = $this->staff();
        $branch = $this->branch();

        return view('livewire.pos.pos-terminal', [
            'branch' => $branch,
            'branches' => BranchScope::isSingleBranch($staff) ? [] : BranchScope::options($staff),
            'catalog' => $menu->catalog($branch),
            'methods' => array_map(fn (PaymentMethod $m) => ['value' => $m->value, 'label' => $m->getLabel()], $pos->methods()),
            'types' => array_map(fn (OrderType $t) => ['value' => $t->value, 'label' => $t->getLabel(), 'location' => $t->requiresLocation()], OrderType::posCases()),
            'canDiscount' => $staff->hasPermission(Permission::PosDiscount),
            'canConfirmTransfer' => $staff->hasPermission(Permission::PaymentsCollectDesk) || $staff->hasPermission(Permission::PaymentsRecordOffline),
        ]);
    }

    /** @return array<string, mixed> */
    private function summary(Order $order): array
    {
        $order->loadMissing('payments');
        $pending = $order->payments->first(fn ($p) => $p->status === PaymentStatus::Pending && $p->method === PaymentMethod::VietQr);
        $cash = $order->payments->first(fn ($p) => $p->method === PaymentMethod::Cash && $p->tendered_amount !== null);
        $qr = null;

        if ($pending !== null) {
            try {
                $instruction = app(PaymentService::class)->instructionFor($pending);
                $qr = [
                    'svg' => $instruction->qrPayload ? VietQr::svg($instruction->qrPayload) : null,
                    'details' => collect($instruction->details)->mapWithKeys(fn ($v, $k) => [(self::DETAIL_LABELS[$k] ?? __($k)) => $v])->all(),
                    'auto' => $instruction->confirmsAutomatically,
                    'has_customer_proof' => app(PaymentService::class)->hasCustomerTransferProof($pending),
                ];
            } catch (DomainException $e) {
                $qr = ['svg' => null, 'details' => [], 'auto' => false, 'error' => __($e->getMessage())];
            }
        }

        return [
            'code' => $order->code,
            'status' => $order->status->value,
            'status_label' => $order->status->getLabel(),
            'paid' => ! in_array($order->status, [OrderStatus::AwaitingPayment, OrderStatus::Cancelled, OrderStatus::Rejected], true),
            'total' => Money::of((string) $order->total, $order->currency)->format(),
            'method' => $order->payment_method->getLabel(),
            'change' => $cash ? Money::of((string) $cash->tendered_amount)->minus(Money::of((string) $cash->amount))->format() : null,
            'tendered' => $cash ? Money::of((string) $cash->tendered_amount)->format() : null,
            'qr' => $qr,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<CartLine>
     */
    private function cartLines(array $lines): array
    {
        return array_values(array_map(fn (array $l, int $i) => new CartLine(
            id: 'pos-'.$i,
            productId: (int) ($l['product_id'] ?? 0),
            variantId: (int) ($l['variant_id'] ?? 0),
            optionIds: array_values(array_map('intval', (array) ($l['option_ids'] ?? []))),
            quantity: (int) ($l['quantity'] ?? 0),
            note: $this->text($l['note'] ?? null, 120),
        ), array_slice($lines, 0, 60), array_keys(array_slice($lines, 0, 60))));
    }

    private function order(string $code): Order
    {
        // Re-scoped to this terminal's branch on every request.
        return Order::query()->where('branch_id', $this->branch()->id)->where('code', $code)->firstOrFail();
    }

    private function branch(): Branch
    {
        // Re-checked on every request: access may have been revoked since mount.
        return BranchScope::resolve($this->staff(), $this->branchId);
    }

    private function staff(): User
    {
        /** @var User */
        return auth()->user();
    }

    private function text(mixed $value, int $max): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
