<?php

declare(strict_types=1);

namespace App\Livewire\Booking;

use App\Data\AvailabilityResult;
use App\Data\GuestDetails;
use App\Data\StayPeriod;
use App\Enums\Accommodation\AccommodationStatus;
use App\Enums\Payment\PaymentMethod;
use App\Exceptions\Domain\DomainException;
use App\Models\AccommodationType;
use App\Models\Branch;
use App\Services\Analytics\WebsiteTracking;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\Performance\ReferralService;
use App\Services\Performance\StaffIncentivePolicyService;
use App\Services\Promotion\PromotionService;
use App\Services\Reservation\BookingDepositService;
use App\Services\Reservation\BookingPolicyService;
use App\Services\Reservation\BranchAvailabilityService;
use App\Services\Reservation\ReservationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Review & confirm a stay. The stay parameters are locked at mount (they
 * cannot be altered from the browser); prices shown and charged are always
 * computed on the server.
 */
final class StayCheckout extends Component
{
    #[Locked]
    public int $branchId;

    #[Locked]
    public ?int $typeId = null;

    #[Locked]
    public string $checkIn = '';

    #[Locked]
    public string $checkOut = '';

    #[Locked]
    public int $guests = 1;

    #[Locked]
    public int $quantity = 1;

    /** One key per checkout render; double submits reuse it and return the same reservation. */
    #[Locked]
    public string $idempotencyKey = '';

    #[Locked]
    public ?int $policyVersion = null;

    public string $guestName = '';

    public string $guestEmail = '';

    public string $guestPhone = '';

    public string $specialRequests = '';

    public string $paymentMethod = '';

    /** Staff referral code: pre-filled from the referral link visited in this session, or typed by the guest. */
    public string $referralCode = '';

    public ?string $setupError = null;

    /** What the guest is typing in the discount-code box. */
    public string $promoInput = '';

    /** The code the guest applied; re-validated on every render and again (under lock) at booking. */
    public string $promoCode = '';

    /** @param array<string, mixed> $params */
    public function mount(Branch $branch, array $params): void
    {
        $this->branchId = $branch->id;
        $this->typeId = isset($params['type']) && ctype_digit((string) $params['type']) ? (int) $params['type'] : null;
        $this->checkIn = (string) ($params['check_in'] ?? '');
        $this->checkOut = (string) ($params['check_out'] ?? '');
        $this->guests = max(1, min((int) ($params['guests'] ?? 1), 20));
        $this->quantity = max(1, min((int) ($params['quantity'] ?? 1), (int) config('campe.reservations.max_units_per_booking')));
        $this->idempotencyKey = (string) Str::uuid();

        $user = auth()->user();
        $this->guestName = (string) $user->name;
        $this->guestEmail = (string) $user->email;
        $this->guestPhone = (string) $user->phone;
        $this->referralCode = (string) session(ReferralService::SESSION_KEY, '');
        $methods = app(PaymentGatewayManager::class)->availableMethods();
        // Suggest paying by VietQR when offered: the stay is secured within minutes.
        $this->paymentMethod = (in_array(PaymentMethod::VietQr, $methods, true) ? PaymentMethod::VietQr : ($methods[0] ?? null))?->value ?? '';
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'guestName' => ['required', 'string', 'max:120'],
            'guestEmail' => ['required', 'email', 'max:255'],
            'guestPhone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\s().-]{8,20}$/'],
            'specialRequests' => ['nullable', 'string', 'max:1000'],
            'referralCode' => ['nullable', 'string', 'max:16'],
            'promoCode' => ['nullable', 'string', 'max:32'],
            'paymentMethod' => ['required', Rule::in(array_map(fn (PaymentMethod $m) => $m->value, app(PaymentGatewayManager::class)->availableMethods()))],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['guestName' => __('họ và tên'), 'guestEmail' => __('email'), 'guestPhone' => __('số điện thoại'), 'specialRequests' => __('yêu cầu đặc biệt'), 'paymentMethod' => __('phương thức thanh toán')];
    }

    public function confirm(ReservationService $reservations): void
    {
        abort_unless(auth()->user()?->canAccessCustomerArea(), 403);
        $this->validate();

        $limiterKey = 'book:'.auth()->id();
        if (RateLimiter::tooManyAttempts($limiterKey, 10)) {
            $this->addError('booking', 'Too many attempts. Please wait a minute and try again.');

            return;
        }
        RateLimiter::hit($limiterKey, 60);

        [$branch, $type, $period] = $this->resolveStay();

        if ($type === null || $period === null) {
            $this->addError('booking', $this->setupError ?? 'This stay is no longer available.');

            return;
        }

        try {
            $reservation = $reservations->book(
                auth()->user(),
                $type,
                $period,
                $this->guests,
                $this->quantity,
                new GuestDetails(trim($this->guestName), trim($this->guestEmail), trim($this->guestPhone), trim($this->specialRequests) ?: null),
                PaymentMethod::from($this->paymentMethod),
                $this->idempotencyKey,
                $this->policyVersion,
                $this->promoCode !== '' ? $this->promoCode : null,
            );
        } catch (DomainException $e) {
            $this->addError('booking', $e->getMessage());

            return;
        }

        try {
            if (app(ReferralService::class)->attributeBooking($reservation, $this->referralCode) !== null) {
                session()->forget(ReferralService::SESSION_KEY);
            }
        } catch (\Throwable $exception) {
            report($exception);
        }

        try {
            app(WebsiteTracking::class)->attribute(session(), $reservation);
        } catch (\Throwable $exception) {
            report($exception);
        }

        $this->redirectRoute('reservations.show', $reservation, navigate: false);
    }

    public function applyPromo(PromotionService $promotions, BranchAvailabilityService $availability, BookingPolicyService $policies): void
    {
        $this->resetErrorBag('promoInput');
        $code = PromotionService::normalizeCode($this->promoInput);
        if ($code === null) {
            $this->addError('promoInput', __('Nhập mã giảm giá.'));

            return;
        }

        $limiterKey = 'promo:'.auth()->id();
        if (RateLimiter::tooManyAttempts($limiterKey, 12)) {
            $this->addError('promoInput', __('Bạn thử quá nhiều lần. Vui lòng đợi một phút.'));

            return;
        }
        RateLimiter::hit($limiterKey, 60);

        [$branch, $type, $period] = $this->resolveStay();
        try {
            $quote = ($type && $period) ? $availability->check($type->setRelation('branch', $branch), $period, $this->guests, $this->quantity, $policies->effective($branch))->quote : null;
        } catch (DomainException) {
            $quote = null;
        }
        if ($quote === null) {
            $this->addError('promoInput', __('Chưa thể áp dụng mã cho lựa chọn này.'));

            return;
        }

        $result = $promotions->quote($promotions->contextForStay($type, $quote, auth()->id()), $code);
        if ($result->codeError !== null) {
            $this->promoCode = '';
            $this->addError('promoInput', __($result->codeError));

            return;
        }

        $this->promoCode = $code;
        $this->promoInput = $code;
    }

    public function removePromo(): void
    {
        $this->promoCode = '';
        $this->promoInput = '';
        $this->resetErrorBag('promoInput');
    }

    /** @return array{0: Branch, 1: ?AccommodationType, 2: ?StayPeriod} */
    private function resolveStay(): array
    {
        $branch = Branch::query()->findOrFail($this->branchId);
        $type = $this->typeId
            ? AccommodationType::query()->where('branch_id', $branch->id)->where('status', AccommodationStatus::Active)->with('amenities')->find($this->typeId)
            : null;

        if ($type === null) {
            $this->setupError = 'Please choose a stay from the availability page.';

            return [$branch, null, null];
        }

        try {
            $period = StayPeriod::fromDates($this->checkIn, $this->checkOut, $branch->today());
        } catch (DomainException $e) {
            $this->setupError = $e->getMessage();

            return [$branch, $type, null];
        }

        return [$branch, $type, $period];
    }

    public function render(BranchAvailabilityService $availability, PaymentGatewayManager $gateways, BookingPolicyService $policies, BookingDepositService $deposits): View
    {
        [$branch, $type, $period] = $this->resolveStay();

        $policy = $policies->effective($branch);
        $this->policyVersion = $policy['version'];
        $rules = $policy['rules'];
        /** @var AvailabilityResult|null $check */
        $check = null;
        try {
            if ($type && $period) {
                $type->setRelation('branch', $branch);
                $check = $availability->check($type, $period, $this->guests, $this->quantity, $policy);
            }
        } catch (DomainException $e) {
            $this->setupError = $e->getMessage();
            $period = null;
        }

        $promotion = null;
        $grandTotal = $check?->quote?->total;
        if ($check?->quote) {
            $promotions = app(PromotionService::class);
            $promotion = $promotions->quote($promotions->contextForStay($type, $check->quote, auth()->id()), $this->promoCode !== '' ? $this->promoCode : null);
            if ($promotion->codeError !== null) {
                // The applied code stopped working (expired, used up): show why and price without it.
                $this->addError('promoInput', __($promotion->codeError));
                $promotion = $promotions->quote($promotions->contextForStay($type, $check->quote, auth()->id()), null);
                $this->promoCode = '';
            }
            $grandTotal = $check->quote->total->minus($promotion->discount);
        }

        $deposit = $grandTotal ? $deposits->quote($grandTotal, $rules) : null;
        $methods = array_values(array_filter($gateways->availableMethods(), fn (PaymentMethod $method): bool => $method->requiresPrepayment() || ($rules['pay_at_branch'] && ($deposit === null || $deposit->isZero()))));

        $referralOn = app(StaffIncentivePolicyService::class)->effective($branch)['commission_enabled'];
        $referralLink = $referralOn && trim($this->referralCode) !== '' ? app(ReferralService::class)->findActive($this->referralCode) : null;

        return view('livewire.booking.stay-checkout', [
            'referralOn' => $referralOn,
            'referralState' => trim($this->referralCode) === '' ? null : ($referralLink?->branch_id === $branch->id ? 'valid' : 'invalid'),
            'branch' => $branch,
            'type' => $type,
            'period' => $period,
            'check' => $check,
            'bookingRules' => $rules,
            'deposit' => $deposit,
            'promotion' => $promotion,
            'grandTotal' => $grandTotal,
            'methods' => $methods,
            'autoConfirm' => array_combine(
                array_map(fn (PaymentMethod $m) => $m->value, $methods),
                array_map(fn (PaymentMethod $m) => $gateways->confirmsAutomatically($m), $methods),
            ),
            'holdMinutes' => array_combine(
                array_map(fn (PaymentMethod $m) => $m->value, $methods),
                array_map(fn (PaymentMethod $m) => $rules['hold_minutes'] ?? $gateways->holdMinutes($m), $methods),
            ),
        ]);
    }
}
