<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Illuminate\Support\Str;

/** Vietnamese titles use sentence case ("Đặt chỗ"), not English Title Case ("Đặt Chỗ"). */
trait SentenceCaseLabels
{
    public static function getTitleCaseModelLabel(): string
    {
        return Str::ucfirst(static::getModelLabel());
    }

    public static function getTitleCasePluralModelLabel(): string
    {
        return Str::ucfirst(static::getPluralModelLabel());
    }
}
