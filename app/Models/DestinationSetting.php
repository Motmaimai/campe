<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Content\DestinationMode;
use Illuminate\Database\Eloquent\Model;

final class DestinationSetting extends Model
{
    public const ID = 1;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['mode' => DestinationMode::class];
    }
}
