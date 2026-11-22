<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Payment\SepayEventResult;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Webhook ledger; unique (gateway, event_id) makes event processing idempotent. */
class PaymentEvent extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['payload'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'processed_at' => 'immutable_datetime',
            'sepay_amount' => 'integer',
            'sepay_result' => SepayEventResult::class,
        ];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
