<?php

namespace App\Filament\Pages;

use App\Support\CurrentHouse;
use App\Support\Rights\EffectivePermissions;
use App\Support\Rights\PermissionCatalog;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;

class Dashboard extends BaseDashboard
{
    protected string $view = 'filament.pages.dashboard';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?int $navigationSort = -2;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->is_active;
    }

    public function getTitle(): string|Htmlable
    {
        return __('pms.dashboard.heading');
    }

    public function getHeading(): string|Htmlable
    {
        return __('pms.dashboard.heading');
    }

    public static function getNavigationLabel(): string
    {
        return __('pms.nav.dashboard');
    }

    protected function getViewData(): array
    {
        $current = app(CurrentHouse::class);
        $house = $current->house;
        $user = auth()->user();
        $rights = app(EffectivePermissions::class);

        return [
            'house' => $house,
            'available' => $current->available,
            'isAdmin' => (bool) $user->is_admin,
            'noRights' => ! $user->is_admin && $house !== null
                && $rights->roleIds($user, $house->id) === []
                && ! $rights->canAny($user, $house->id, PermissionCatalog::keys()),
            'firstName' => $user->first_name ?: Str::before(trim($user->name), ' '),
            'address' => $house
                ? collect([$house->street, trim($house->zip.' '.$house->city)])->filter()->implode(', ')
                : '',
        ];
    }
}
