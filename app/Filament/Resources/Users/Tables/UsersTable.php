<?php

namespace App\Filament\Resources\Users\Tables;

use Filament\Actions\EditAction;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('pms.user.columns.name'))->searchable()->sortable()->weight(FontWeight::SemiBold),
                TextColumn::make('email')->label(__('pms.user.columns.email'))->searchable(),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make()->label(__('pms.common.edit')),
            ])
            ->toolbarActions([]);
    }
}
