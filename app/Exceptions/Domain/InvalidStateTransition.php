<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use BackedEnum;
use Filament\Support\Contracts\HasLabel;

final class InvalidStateTransition extends DomainException
{
    public static function between(string $subject, BackedEnum $from, BackedEnum $to): self
    {
        $label = fn (BackedEnum $s): string => $s instanceof HasLabel ? (string) $s->getLabel() : (string) $s->value;

        return new self("This {$subject} is {$label($from)} and cannot be changed to {$label($to)}.");
    }

    public function status(): int
    {
        return 409;
    }
}
