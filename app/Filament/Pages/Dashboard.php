<?php

namespace App\Filament\Pages;

use App\Enums\Role;
use App\Support\CurrentHouse;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;

class Dashboard extends BaseDashboard
{
    protected string $view = 'filament.pages.dashboard';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?int $navigationSort = -2;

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

        return [
            'house' => $house,
            'available' => $current->available,
            'isAdmin' => $user->hasRole(Role::Admin->value),
            'firstName' => $user->first_name ?: Str::before(trim($user->name), ' '),
            'address' => $house
                ? collect([$house->street, trim($house->zip.' '.$house->city)])->filter()->implode(', ')
                : '',
        ];
    }
}
