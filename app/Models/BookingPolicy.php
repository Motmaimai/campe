<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class BookingPolicy extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['rules' => 'array', 'locked_rules' => 'array', 'version' => 'integer'];
    }
}
