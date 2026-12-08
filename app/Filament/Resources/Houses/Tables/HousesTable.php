<?php

namespace App\Filament\Resources\Houses\Tables;

use App\Actions\Houses\SetHouseActive;
use App\Models\House;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class HousesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('pms.house.columns.name'))->searchable()->sortable()->weight(FontWeight::SemiBold),
                TextColumn::make('city')->label(__('pms.house.columns.city'))->sortable(),
                TextColumn::make('check_in_time')->label(__('pms.house.columns.check_in'))->time('H:i'),
                TextColumn::make('check_out_time')->label(__('pms.house.columns.check_out'))->time('H:i'),
                TextColumn::make('is_active')->label(__('pms.house.columns.status'))->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('pms.common.active') : __('pms.common.inactive'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->defaultSort('name')
            ->paginationPageOptions([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->filters([
                TernaryFilter::make('is_active')->label(__('pms.house.filters.status'))
                    ->placeholder(__('pms.common.all'))
                    ->trueLabel(__('pms.common.active'))
                    ->falseLabel(__('pms.common.inactive')),
            ])
            ->recordActions([
                EditAction::make()->label(__('pms.common.edit')),
                Action::make('deactivate')->label(__('pms.common.deactivate'))->color('danger')
                    ->visible(fn (House $record): bool => $record->is_active)
                    ->requiresConfirmation()
                    ->modalHeading(__('pms.house.modal.deactivate.heading'))
                    ->modalDescription(fn (House $record): string => __('pms.house.modal.deactivate.body', ['name' => $record->name]))
                    ->modalSubmitActionLabel(__('pms.house.modal.deactivate.confirm'))
                    ->modalCancelActionLabel(__('pms.house.modal.deactivate.cancel'))
                    ->action(fn (House $record) => app(SetHouseActive::class)->handle(auth()->user(), $record, false)),
                Action::make('activate')->label(__('pms.common.activate'))
                    ->visible(fn (House $record): bool => ! $record->is_active)
                    ->action(function (House $record): void {
                        app(SetHouseActive::class)->handle(auth()->user(), $record, true);
                        Notification::make()->title(__('pms.house.notifications.activated.title'))->success()->send();
                    }),
            ])
            ->toolbarActions([])
            ->emptyStateIcon('heroicon-o-building-office-2')
            ->emptyStateHeading(fn (): string => House::query()->exists() ? __('pms.house.empty_filtered.heading') : __('pms.house.empty.heading'))
            ->emptyStateDescription(fn (): string => House::query()->exists() ? __('pms.house.empty_filtered.body') : __('pms.house.empty.body'))
            ->emptyStateActions([
                CreateAction::make()->label(__('pms.house.actions.create')),
            ]);
    }
}
