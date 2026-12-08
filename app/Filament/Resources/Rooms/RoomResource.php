<?php

namespace App\Filament\Resources\Rooms;

use App\Actions\Inventory\ListRooms as ListRoomsAction;
use App\Actions\Inventory\SaveRoom;
use App\Filament\Concerns\HouseMasterDataAccess;
use App\Filament\Resources\Rooms\Pages\CreateRoom;
use App\Filament\Resources\Rooms\Pages\EditRoom;
use App\Filament\Resources\Rooms\Pages\ListRooms;
use App\Filament\Resources\Rooms\RelationManagers\BedsRelationManager;
use App\Models\House\Room;
use App\Models\House\RoomType;
use App\Support\CurrentHouse;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RoomResource extends Resource
{
    use HouseMasterDataAccess;

    protected static ?string $model = Room::class;

    protected static ?string $slug = 'rooms';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-home-modern';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getModelLabel(): string
    {
        return __('pms.room.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pms.room.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('pms.nav.rooms');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('pms.nav.group.master_data');
    }

    public static function getEloquentQuery(): Builder
    {
        return app(ListRoomsAction::class)->query(auth()->user(), (int) app(CurrentHouse::class)->house?->id);
    }

    public static function form(Schema $schema): Schema
    {
        // Eindeutigkeit prüft die Action, nicht Filament.
        return $schema->components([
            TextInput::make('number')->label(__('pms.room.fields.number'))->required()->maxLength(20),
            TextInput::make('floor')->label(__('pms.room.fields.floor'))->integer()->minValue(-20)->maxValue(200),
            Select::make('room_type_id')->label(__('pms.room.fields.type'))->required()
                ->options(fn (?Room $record): array => RoomType::query()
                    ->where('is_active', true)
                    ->orWhere('id', $record?->room_type_id)
                    ->orderBy('name_de')->pluck('name_de', 'id')->all()),
            Select::make('gender')->label(__('pms.room.fields.gender'))->required()->default('mixed')
                ->selectablePlaceholder(false)
                ->options(fn (): array => __('pms.room.genders')),
            Toggle::make('is_active')->label(__('pms.common.active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->label(__('pms.room.fields.number'))->searchable()->sortable(),
                TextColumn::make('floor')->label(__('pms.room.fields.floor'))->sortable(),
                TextColumn::make('roomType.name_de')->label(__('pms.room.fields.type')),
                TextColumn::make('gender')->label(__('pms.room.fields.gender'))
                    ->formatStateUsing(fn (string $state): string => __('pms.room.genders.'.$state)),
                TextColumn::make('is_active')->label(__('pms.common.status'))->badge()
                    ->formatStateUsing(fn (bool $state): string => __('pms.common.'.($state ? 'active' : 'inactive')))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->defaultSort('number')
            ->recordActions([
                EditAction::make()->label(__('pms.common.edit')),
                Action::make('toggleActive')
                    ->label(fn (Room $record): string => __('pms.common.'.($record->is_active ? 'deactivate' : 'activate')))
                    ->color('gray')
                    ->authorize(fn (Room $record): bool => self::canEdit($record))
                    ->action(fn (Room $record, ListRooms $livewire) => app(SaveRoom::class)->handle(
                        auth()->user(), $livewire->boundHouseId, ['is_active' => ! $record->is_active], $record->id,
                    )),
            ])
            ->toolbarActions([])
            ->emptyStateIcon('heroicon-o-home-modern')
            ->emptyStateHeading(__('pms.room.empty.heading'))
            ->emptyStateDescription(__('pms.room.empty.body'));
    }

    public static function getRelations(): array
    {
        return [BedsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRooms::route('/'),
            'create' => CreateRoom::route('/create'),
            'edit' => EditRoom::route('/{record}/edit'),
        ];
    }
}
