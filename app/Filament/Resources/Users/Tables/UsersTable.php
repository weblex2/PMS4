<?php

namespace App\Filament\Resources\Users\Tables;

use App\Enums\Role;
use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['roles', 'houses']))
            ->columns([
                TextColumn::make('name')->label(__('pms.user.columns.name'))->searchable()->sortable()->weight(FontWeight::SemiBold),
                TextColumn::make('email')->label(__('pms.user.columns.email'))->searchable(),
                TextColumn::make('role_labels')->label(__('pms.user.columns.roles'))->badge()->color('gray')
                    ->state(fn (User $record): array => $record->roles->pluck('name')
                        ->map(fn (string $name): string => Role::from($name)->label())->all()),
                TextColumn::make('house_names')->label(__('pms.user.columns.houses'))->badge()->color('gray')
                    ->state(function (User $record): array {
                        $names = $record->houses->sortBy('name')->pluck('name');
                        $shown = $names->take(3)->all();
                        if ($names->count() > 3) {
                            $shown[] = __('pms.user.columns.houses_more', ['count' => $names->count() - 3]);
                        }

                        return $shown;
                    }),
                IconColumn::make('two_factor')->label(__('pms.user.columns.two_factor'))->boolean()
                    ->state(fn (User $record): bool => filled($record->app_authentication_secret))
                    ->trueIcon('heroicon-m-check-circle')
                    ->falseIcon('heroicon-m-minus-circle')
                    ->tooltip(fn (User $record): string => filled($record->app_authentication_secret)
                        ? __('pms.user.columns.two_factor_on') : __('pms.user.columns.two_factor_off')),
                TextColumn::make('is_active')->label(__('pms.user.columns.status'))->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('pms.common.active') : __('pms.common.inactive'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->defaultSort('name')
            ->paginationPageOptions([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->recordActions([
                EditAction::make()->label(__('pms.common.edit')),
            ])
            ->toolbarActions([]);
    }
}
