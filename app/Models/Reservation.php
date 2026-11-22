<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Enums\Reservation\StayPhase;
use App\Models\Concerns\BelongsToBranch;
use App\Support\Money;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Reservations are created and transitioned exclusively by ReservationService,
 * which sets every attribute explicitly; nothing is mass-assignable.
 */
class Reservation extends Model
{
    use BelongsToBranch;

    /** @use HasFactory<ReservationFactory> */
    use HasFactory;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => ReservationStatus::class,
            'payment_method' => PaymentMethod::class,
            'check_in' => DateOnly::class,
            'check_out' => DateOnly::class,
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'total' => 'decimal:2',
            'nights' => 'integer',
            'quantity' => 'integer',
            'guests' => 'integer',
            'hold_expires_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'checked_in_at' => 'immutable_datetime',
            'checked_out_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'expired_at' => 'immutable_datetime',
            'checkin_requested_at' => 'immutable_datetime',
            'checkout_requested_at' => 'immutable_datetime',
            'checkin_details' => 'array',
            'booking_policy_snapshot' => 'array',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<AccommodationType, $this> */
    public function accommodationType(): BelongsTo
    {
        return $this->belongsTo(AccommodationType::class);
    }

    /** @return HasMany<ReservationNight, $this> */
    public function nightsBreakdown(): HasMany
    {
        return $this->hasMany(ReservationNight::class)->orderBy('date');
    }

    /** @return BelongsToMany<AccommodationUnit, $this> */
    public function units(): BelongsToMany
    {
        return $this->belongsToMany(AccommodationUnit::class, 'reservation_units')->withTimestamps();
    }

    /** @return MorphMany<Payment, $this> */
    /** @return HasMany<RoomHandover, $this> */
    public function handovers(): HasMany
    {
        return $this->hasMany(RoomHandover::class);
    }

    /** @return HasMany<RoomInspectionIncident, $this> */
    public function incidents(): HasMany
    {
        return $this->hasMany(RoomInspectionIncident::class)->latest('id');
    }

    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable')->latest('id');
    }

    /** @return HasOne<Review, $this> */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    /** Reservations that currently occupy inventory (unexpired holds included). */
    public function scopeOccupying(Builder $query): void
    {
        $query->where(function (Builder $q): void {
            $q->whereIn('status', [ReservationStatus::Confirmed, ReservationStatus::CheckedIn])
                ->orWhere(function (Builder $q): void {
                    $q->where('status', ReservationStatus::PendingPayment)
                        ->where('hold_expires_at', '>', now());
                });
        });
    }

    public function totalMoney(): Money
    {
        return Money::of($this->total, $this->currency);
    }

    /** Net captured amount from payments (succeeded minus refunds). */
    public function paidMoney(): Money
    {
        $paid = Money::zero($this->currency);

        foreach ($this->payments()->whereIn('status', PaymentStatus::capturedCases())->with('refunds')->get() as $payment) {
            $paid = $paid->plus($payment->netCapturedMoney());
        }

        return $paid;
    }

    public function balanceDueMoney(): Money
    {
        $due = $this->totalMoney()->minus($this->paidMoney());

        return $due->isNegative() ? Money::zero($this->currency) : $due;
    }

    /** Drink orders linked to this stay (charged to it or delivered to it). */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function charges(): HasMany
    {
        return $this->hasMany(StayCharge::class);
    }

    public function invoices(): MorphMany
    {
        return $this->morphMany(Invoice::class, 'invoiceable');
    }

    /** Where the guest is in their trip today (branch business date). */
    public function stayPhase(): StayPhase
    {
        $today = $this->branch->today();

        return match ($this->status) {
            ReservationStatus::PendingPayment => StayPhase::AwaitingPayment,
            ReservationStatus::Confirmed => $today->gte($this->check_in) ? StayPhase::AwaitingCheckIn : StayPhase::Upcoming,
            ReservationStatus::CheckedIn => $this->checkout_requested_at !== null || $today->gte($this->check_out) ? StayPhase::AwaitingCheckOut : StayPhase::InHouse,
            ReservationStatus::CheckedOut => StayPhase::Completed,
            ReservationStatus::Cancelled, ReservationStatus::Expired, ReservationStatus::NoShow => StayPhase::Cancelled,
        };
    }

    /** Online check-in is open from the day before arrival until the last night. */
    public function onlineCheckInOpen(): bool
    {
        $today = $this->branch->today();

        return $this->status === ReservationStatus::Confirmed
            && $today->gte($this->check_in->subDay())
            && $today->lt($this->check_out);
    }

    public function isActiveStay(): bool
    {
        return $this->status === ReservationStatus::CheckedIn;
    }
}
