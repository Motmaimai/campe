<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\User\Permission;
use App\Filament\NavigationGroup;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

final class SepayTransactions extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Finance;

    protected static ?string $navigationLabel = 'Giao dịch SePay';

    protected static ?string $title = 'Giao dịch SePay';

    protected string $view = 'filament.pages.sepay-transactions';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission(Permission::SepayTransactionsView);
    }
}
