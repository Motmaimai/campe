<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Exceptions\Domain\DomainException;
use Closure;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;

/** Runs a Service call from a Filament action and reports the outcome as a notification. */
final class DomainAction
{
    public static function run(Closure $operation, string $successTitle): bool
    {
        try {
            $operation();
        } catch (DomainException $e) {
            Notification::make()->title('Không thể thực hiện')->body($e->getMessage())->danger()->send();

            return false;
        } catch (AuthorizationException $e) {
            Notification::make()->title('Không được phép')->body($e->getMessage())->danger()->send();

            return false;
        }

        Notification::make()->title($successTitle)->success()->send();

        return true;
    }
}
