<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentPurpose;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Payment\RefundStatus;
use App\Models\Concerns\BelongsToBranch;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** State changes only through PaymentService / RefundService. */
class Payment extends Model
{
    use BelongsToBranch;

    protected $guarded = ['*'];

    /** @var list<string> */
    protected $hidden = ['proof_path', 'customer_proof_path'];

    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'purpose' => PaymentPurpose::class,
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'tendered_amount' => 'decimal:2',
            'expires_at' => 'immutable_datetime',
            'succeeded_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
            'customer_transfer_reported_at' => 'immutable_datetime',
        ];
    }

    public function acceptsCustomerTransferProof(): bool
    {
        return $this->payable_type === (new Order)->getMorphClass()
            && $this->method === PaymentMethod::VietQr
            && $this->status === PaymentStatus::Pending
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return HasMany<Refund, $this> */
    /** Staff member who recorded/confirmed the payment by hand. */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function amountMoney(): Money
    {
        return Money::of($this->amount, $this->currency);
    }

    public function refundedMoney(): Money
    {
        $total = Money::zero($this->currency);

        foreach ($this->refunds as $refund) {
            if ($refund->status === RefundStatus::Succeeded) {
                $total = $total->plus(Money::of($refund->amount, $this->currency));
            }
        }

        return $total;
    }

    public function netCapturedMoney(): Money
    {
        if (! in_array($this->status, PaymentStatus::capturedCases(), true)) {
            return Money::zero($this->currency);
        }

        return $this->amountMoney()->minus($this->refundedMoney());
    }
}
