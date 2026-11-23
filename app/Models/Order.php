<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Models\Concerns\BelongsToBranch;
use App\Support\Money;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Created and transitioned exclusively by OrderService. */
#[Hidden(['guest_checkout_hash'])]
class Order extends Model
{
    use BelongsToBranch;

    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    protected $guarded = ['*'];

    /** @var array<string, mixed> */
    protected $attributes = ['channel' => 'online'];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'type' => OrderType::class,
            'channel' => OrderChannel::class,
            'payment_method' => PaymentMethod::class,
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'payment_due_by' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'preparing_at' => 'immutable_datetime',
            'ready_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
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

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return MorphMany<Payment, $this> */
    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable')->latest('id');
    }

    public function totalMoney(): Money
    {
        return Money::of($this->total, $this->currency);
    }

    /** The stay this order belongs to, if any. */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<QrServiceLocation, $this> */
    public function qrServiceLocation(): BelongsTo
    {
        return $this->belongsTo(QrServiceLocation::class);
    }

    public function invoices(): MorphMany
    {
        return $this->morphMany(Invoice::class, 'invoiceable');
    }

    /** Staff member who rang up a POS sale. */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isPos(): bool
    {
        return $this->channel === OrderChannel::Pos;
    }

    public function isChargedToStay(): bool
    {
        return $this->payment_method === PaymentMethod::ChargeToStay;
    }
}
