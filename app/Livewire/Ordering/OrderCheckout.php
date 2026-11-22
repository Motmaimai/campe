<?php

declare(strict_types=1);

namespace App\Livewire\Ordering;

use App\Data\CheckoutDetails;
use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Exceptions\Domain\DomainException;
use App\Models\Branch;
use App\Models\Reservation;
use App\Services\Order\CartService;
use App\Services\Order\OrderPricingService;
use App\Services\Order\OrderService;
use App\Services\Order\QrOrderingService;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\Stay\StayLocator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class OrderCheckout extends Component
{
    #[Locked]
    public int $branchId;

    #[Locked]
    public ?string $qrToken = null;

    #[Locked]
    public ?int $qrLocationId = null;

    #[Locked]
    public ?string $qrLabel = null;

    #[Locked]
    public ?string $qrType = null;

    #[Locked]
    public string $idempotencyKey = '';

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $type = 'pickup';

    public string $location = '';

    public string $notes = '';

    public string $paymentMethod = 'pay_at_branch';

    /** The guest's in-house stay at this branch, re-checked by OrderService. */
    #[Locked]
    public ?int $stayId = null;

    public function mount(Branch $branch, ?string $qrToken = null): void
    {
        $this->branchId = $branch->id;
        $this->idempotencyKey = (string) Str::uuid();
        $user = auth()->user();
        $this->name = (string) $user->name;
        $this->phone = (string) $user->phone;
        $this->email = (string) $user->email;

        if ($qrToken !== null) {
            $qr = app(QrOrderingService::class);
            $location = $qr->resolve($qrToken);
            abort_unless($location->branch_id === $branch->id, 404);
            $stay = $qr->requireStay($user, $location);
            $this->stayId = $stay?->id;
            $this->phone = $this->phone !== '' ? $this->phone : (string) $stay?->guest_phone;
            $this->qrToken = $qrToken;
            $this->qrLocationId = $location->id;
            $this->qrLabel = $location->label();
            $this->type = $this->qrType = $location->orderType()->value;
            $this->location = $this->qrLabel;
            $this->paymentMethod = ($this->methods()[0] ?? null)?->value ?? '';

            return;
        }

        $stay = app(StayLocator::class)->inHouseAt($user, $branch->id);
        if ($stay !== null) {
            $this->stayId = $stay->id;
            $this->phone = $this->phone !== '' ? $this->phone : (string) $stay->guest_phone;
            $this->paymentMethod = PaymentMethod::ChargeToStay->value;
            if ($branch->offers_site_delivery) {
                $this->type = OrderType::SiteDelivery->value;
                $this->location = $stay->units->pluck('name')->join(', ');
            }
        }
    }

    /** @return list<PaymentMethod> */
    private function methods(): array
    {
        $orders = app(OrderService::class);
        $methods = $this->qrToken === null ? $orders->availableMethods() : $orders->qrMethods();

        return $this->stayId !== null ? [PaymentMethod::ChargeToStay, ...$methods] : $methods;
    }

    /** @return list<OrderType> */
    private function types(Branch $branch): array
    {
        if ($this->qrType !== null) {
            return [OrderType::from($this->qrType)];
        }

        return array_values(array_filter(OrderType::onlineCases(), fn (OrderType $t) => $t !== OrderType::SiteDelivery || $branch->offers_site_delivery));
    }

    public function placeOrder(OrderService $orders, CartService $cart): void
    {
        abort_unless(auth()->user()?->canAccessCustomerArea(), 403);
        $branch = Branch::query()->findOrFail($this->branchId);
        $cart = $cart->forLocation($this->qrLocationId);
        if ($this->qrType !== null) {
            $this->type = $this->qrType;
            $this->location = $this->qrLabel;
        }

        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\s().-]{8,20}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'type' => ['required', Rule::in(array_map(fn (OrderType $t) => $t->value, $this->types($branch)))],
            'location' => [Rule::requiredIf(fn () => OrderType::tryFrom($this->type)?->requiresLocation() ?? false), 'nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'paymentMethod' => ['required', Rule::in(array_map(fn (PaymentMethod $m) => $m->value, $this->methods()))],
        ]);

        $limiterKey = 'order:'.auth()->id();
        if (RateLimiter::tooManyAttempts($limiterKey, 10)) {
            $this->addError('order', 'Too many attempts. Please wait a minute.');

            return;
        }
        RateLimiter::hit($limiterKey, 60);

        try {
            $order = $orders->place(
                auth()->user(),
                $branch,
                $cart->lines($branch),
                new CheckoutDetails(trim($this->name), trim($this->phone), trim($this->email) ?: null, OrderType::from($this->type), trim($this->location) ?: null, trim($this->notes) ?: null, $this->stayId, $this->qrToken),
                PaymentMethod::from($this->paymentMethod),
                $this->idempotencyKey,
            );
        } catch (DomainException $e) {
            $this->addError('order', $e->getMessage());

            return;
        }

        $cart->clear($branch);

        $this->redirect($order->payment_method->requiresPrepayment()
            ? route('payments.pay', $order->payments()->firstOrFail())
            : route('orders.show', $order));
    }

    public function render(CartService $cart, OrderPricingService $pricing, PaymentGatewayManager $gateways): View
    {
        $branch = Branch::query()->findOrFail($this->branchId);
        $methods = $this->methods();

        return view('livewire.ordering.order-checkout', [
            'branch' => $branch,
            'cart' => $pricing->price($branch, $cart->forLocation($this->qrLocationId)->lines($branch)),
            'menuUrl' => $this->qrToken === null ? route('branches.menu', $branch) : route('qr.menu', $this->qrToken),
            'types' => $this->types($branch),
            'methods' => $methods,
            'autoConfirm' => collect($methods)->mapWithKeys(fn (PaymentMethod $m) => [$m->value => $m !== PaymentMethod::ChargeToStay && $gateways->confirmsAutomatically($m)])->all(),
            'windows' => collect($methods)->mapWithKeys(fn (PaymentMethod $m) => [$m->value => $m === PaymentMethod::ChargeToStay ? 0 : $gateways->orderPaymentWindowMinutes($m)])->all(),
            'stay' => $this->stayId ? Reservation::query()->find($this->stayId) : null,
        ]);
    }
}
