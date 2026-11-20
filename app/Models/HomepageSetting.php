<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Content\HomepageMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Single-row homepage configuration. Written only through HomepageSettingsService. */
class HomepageSetting extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'mode' => HomepageMode::class,
            'featured_amenity_ids' => 'array',
            'featured_accommodation_type_ids' => 'array',
            'sections' => 'array',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function featuredBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'featured_branch_id');
    }
}
