<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Order\OrderType;
use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Hidden(['token'])]
final class QrServiceLocation extends Model
{
    use BelongsToBranch;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<AccommodationUnit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(AccommodationUnit::class, 'accommodation_unit_id');
    }

    public function orderType(): OrderType
    {
        return $this->accommodation_unit_id === null ? OrderType::DineIn : OrderType::SiteDelivery;
    }

    public function label(): string
    {
        return $this->unit?->name ?? ($this->area ? $this->area.' · '.$this->name : $this->name);
    }
}
