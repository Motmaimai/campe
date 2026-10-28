<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/** Human-friendly unique public codes (no ambiguous characters such as 0/O, 1/I). */
final class CodeGenerator
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** @param class-string<Model> $model */
    public static function unique(string $model, string $prefix, int $length = 7, string $column = 'code'): string
    {
        do {
            $code = $prefix;
            for ($i = 0; $i < $length; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while ($model::query()->where($column, $code)->exists());

        return $code;
    }
}
