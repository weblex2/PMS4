<?php

namespace App\Filament\Resources\Users\Tables;

use App\Actions\Users\SetUserActive;
use App\Enums\Role;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['roles', 'houses']))
            ->columns([
                TextColumn::make('first_name')->label(__('pms.user.columns.first_name'))->searchable()->sortable(),
                TextColumn::make('name')->label(__('pms.user.columns.name'))->searchable()->sortable()->weight(FontWeight::SemiBold),
                TextColumn::make('email')->label(__('pms.user.columns.email'))->searchable(),
                IconColumn::make('is_admin')->label(__('pms.user.columns.is_admin'))->boolean()
                    ->trueIcon('heroicon-m-check-circle')
                    ->falseIcon('heroicon-m-minus-circle')
                    ->tooltip(fn (User $record): string => $record->is_admin
                        ? __('pms.user.columns.is_admin_on') : __('pms.user.columns.is_admin_off'))
                    ->extraAttributes(fn (User $record): array => ['aria-label' => $record->is_admin
                        ? __('pms.user.columns.is_admin_on') : __('pms.user.columns.is_admin_off')]),
                TextColumn::make('role_labels')->label(__('pms.user.columns.roles'))->badge()->color('gray')
                    ->state(fn (User $record): array => $record->roles->pluck('name')
                        ->map(fn (string $name): ?string => Role::tryFrom($name)?->label())->filter()->values()->all()),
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
            ->filters([
                SelectFilter::make('role')->label(__('pms.user.filters.role'))
                    ->options(collect(Role::cases())->mapWithKeys(fn (Role $role): array => [$role->value => $role->label()])->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->role($data['value'])
                        : $query),
                TernaryFilter::make('is_admin')->label(__('pms.user.filters.is_admin'))
                    ->placeholder(__('pms.common.all'))
                    ->trueLabel(__('pms.common.yes'))
                    ->falseLabel(__('pms.common.no')),
                TernaryFilter::make('is_active')->label(__('pms.user.filters.status'))
                    ->placeholder(__('pms.common.all'))
                    ->trueLabel(__('pms.common.active'))
                    ->falseLabel(__('pms.common.inactive')),
            ])
            ->recordActions([
                EditAction::make()->label(__('pms.common.edit')),
                Action::make('deactivate')->label(__('pms.common.deactivate'))->color('danger')
                    ->visible(fn (User $record): bool => $record->is_active && ! $record->is(auth()->user()))
                    ->requiresConfirmation()
                    ->modalHeading(__('pms.user.modal.deactivate.heading'))
                    ->modalDescription(fn (User $record): string => __('pms.user.modal.deactivate.body', ['name' => $record->getFilamentName()]))
                    ->modalSubmitActionLabel(__('pms.user.modal.deactivate.confirm'))
                    ->modalCancelActionLabel(__('pms.user.modal.deactivate.cancel'))
                    ->action(function (User $record): void {
                        try {
                            app(SetUserActive::class)->handle(auth()->user(), $record, false);
                        } catch (ValidationException $e) {
                            Notification::make()->danger()
                                ->title(__('pms.user.notifications.last_admin.title'))
                                ->body($e->getMessage())
                                ->send();
                        }
                    }),
                Action::make('activate')->label(__('pms.common.activate'))
                    ->visible(fn (User $record): bool => ! $record->is_active)
                    ->action(function (User $record): void {
                        app(SetUserActive::class)->handle(auth()->user(), $record, true);
                        Notification::make()->title(__('pms.user.notifications.activated.title'))->success()->send();
                    }),
            ])
            ->toolbarActions([])
            ->emptyStateHeading(__('pms.user.empty.heading'))
            ->emptyStateDescription(__('pms.user.empty.body'));
    }
}
