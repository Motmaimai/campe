<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Email\EmailGroup;
use Illuminate\Database\Eloquent\Model;

/** Editable email content. Written through EmailTemplateService / the admin. */
class EmailTemplate extends Model
{
    protected $fillable = ['name', 'subject', 'html', 'text', 'is_enabled'];

    protected function casts(): array
    {
        return [
            'group' => EmailGroup::class,
            'is_enabled' => 'boolean',
        ];
    }
}
