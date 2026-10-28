<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

#[Fillable(['branch_id', 'path', 'alt_text', 'caption', 'sort_order'])]
class BranchImage extends Model
{
    use BelongsToBranch;

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }
}
