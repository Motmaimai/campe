<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Enums\User\Permission;
use App\Filament\NavigationGroup;
use App\Filament\Pages\Dashboard;
use App\Filament\Support\InitialsAvatarProvider;
use App\Http\Middleware\UseAdminLocale;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName('Quản trị Campe')
            ->favicon(asset('favicon.svg'))
            ->colors([
                'primary' => Color::hex('#2f5d46'),
                'gray' => Color::Stone,
                'info' => Color::Sky,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'danger' => Color::Rose,
            ])
            ->font('Inter')
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn () => view('filament.admin-styles'))
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_END, fn () => view('filament.admin-sidebar'))
            ->maxContentWidth(Width::Full)
            ->sidebarCollapsibleOnDesktop()
            ->databaseTransactions()
            ->navigationGroups(NavigationGroup::class)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([Dashboard::class])
            ->navigationItems([
                NavigationItem::make('Phân ca & bảng công')
                    ->url(fn (): string => route('staff.attendance'))
                    ->icon('heroicon-o-clock')
                    ->visible(fn (): bool => (bool) auth()->user()?->hasPermission(Permission::StaffManage)),
                NavigationItem::make('Cổng vận hành & POS')
                    ->url(fn (): string => route('staff.dashboard'))
                    ->icon('heroicon-o-calculator')
                    ->sort(-1)
                    ->visible(fn (): bool => (bool) auth()->user()?->hasPermission(Permission::PosOperate)),
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            // Persistent so Livewire update requests from the panel keep the admin locale too.
            ->middleware([UseAdminLocale::class], isPersistent: true)
            ->authMiddleware([
                Authenticate::class,
            ], isPersistent: true);
    }
}
