<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\DateOnly;
use Carbon\CarbonInterface;
use Database\Factories\AccommodationRateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['accommodation_type_id', 'name', 'starts_on', 'ends_on', 'nightly_price', 'weekdays', 'priority', 'uses_policy_weekend'])]
class AccommodationRate extends Model
{
    /** @use HasFactory<AccommodationRateFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'starts_on' => DateOnly::class,
            'ends_on' => DateOnly::class,
            'nightly_price' => 'decimal:2',
            'weekdays' => 'array',
            'priority' => 'integer',
            'uses_policy_weekend' => 'boolean',
        ];
    }

    /** @return BelongsTo<AccommodationType, $this> */
    public function accommodationType(): BelongsTo
    {
        return $this->belongsTo(AccommodationType::class);
    }

    public function appliesTo(CarbonInterface $night): bool
    {
        if ($night->lt($this->starts_on) || $night->gt($this->ends_on)) {
            return false;
        }

        $weekdays = $this->weekdays;

        return $weekdays === null || $weekdays === [] || in_array($night->dayOfWeek, array_map('intval', $weekdays), true);
    }
}
