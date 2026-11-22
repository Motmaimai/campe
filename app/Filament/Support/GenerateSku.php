<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class GenerateSku
{
    public static function action(string $field, string $table, string $fallback, ?string $prefix = null): Action
    {
        return Action::make('generateSku')
            ->label('Tạo mã tự động')
            ->tooltip('Tạo mã tự động')
            ->icon(Heroicon::OutlinedSparkles)
            ->action(function (Get $get, Set $set) use ($field, $table, $fallback, $prefix): void {
                $stem = Str::slug(trim(($prefix ?? '').' '.(string) $get('name')));
                $stem = strtoupper(substr($stem, 0, 29)) ?: $fallback;
                do {
                    $code = $stem.'-'.strtoupper(bin2hex(random_bytes(5)));
                } while (DB::table($table)->where($field, $code)->exists());

                $set($field, $code);
            });
    }
}
