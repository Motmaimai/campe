<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Invoice\InvoiceType;
use App\Models\Concerns\BelongsToBranch;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Immutable snapshot issued by InvoiceService. Internal service invoice, not a tax e-invoice. */
class Invoice extends Model
{
    use BelongsToBranch;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'type' => InvoiceType::class,
            'lines' => 'array',
            'subtotal' => 'decimal:2',
            'surcharge_total' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_total' => 'decimal:2',
            'balance_due' => 'decimal:2',
            'issued_at' => 'immutable_datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    public function invoiceable(): MorphTo
    {
        return $this->morphTo();
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function balanceMoney(): Money
    {
        return Money::of($this->balance_due, $this->currency);
    }

    public function isPaid(): bool
    {
        return $this->balanceMoney()->isZero();
    }
}
