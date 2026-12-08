<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Dashboard;
use App\Http\Middleware\SetCurrentHouse;
use App\Http\Middleware\SetLocale;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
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
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login()
            ->profile(EditProfile::class, isSimple: false)
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: false)
            ->darkMode(false)
            ->brandName('PMS')
            ->brandLogo(fn () => view('filament.brand'))
            ->brandLogoHeight('2rem')
            ->colors([
                'primary' => [50 => '#F0FDFA', 100 => '#CCFBF1', 200 => '#99F6E4', 300 => '#5EEAD4', 400 => '#14B8A6',
                    500 => '#0F766E', 600 => '#115E59', 700 => '#134E4A', 800 => '#0F3F3C', 900 => '#042F2E', 950 => '#021F1E'],
                'danger' => [50 => '#FEF2F2', 100 => '#FEE2E2', 200 => '#FECACA', 300 => '#FCA5A5', 400 => '#DC2626',
                    500 => '#DC2626', 600 => '#B91C1C', 700 => '#991B1B', 800 => '#7F1D1D', 900 => '#651616', 950 => '#450A0A'],
                'warning' => [50 => '#FFFBEB', 100 => '#FEF3C7', 200 => '#FDE68A', 300 => '#FCD34D', 400 => '#D97706',
                    500 => '#B45309', 600 => '#92400E', 700 => '#78350F', 800 => '#78350F', 900 => '#451A03', 950 => '#2A1002'],
                'success' => Color::Green,
                'info' => Color::Sky,
                'gray' => Color::Slate,
            ])
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn (): View => view('filament.house-switcher'))
            ->sidebarCollapsibleOnDesktop()
            // Nach dem Speichern zurück zur Übersicht.
            ->resourceCreatePageRedirect('index')
            ->resourceEditPageRedirect('index')
            ->globalSearch(false)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->authMiddleware([SetLocale::class, SetCurrentHouse::class], isPersistent: true);
    }
}
