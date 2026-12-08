<?php

namespace App\Filament\Resources\RoomTypes;

use App\Actions\Inventory\ListRoomTypes as ListRoomTypesAction;
use App\Actions\Inventory\SaveRoomType;
use App\Filament\Concerns\HouseMasterDataAccess;
use App\Filament\Resources\RoomTypes\Pages\CreateRoomType;
use App\Filament\Resources\RoomTypes\Pages\EditRoomType;
use App\Filament\Resources\RoomTypes\Pages\ListRoomTypes;
use App\Models\House\Amenity;
use App\Models\House\RoomType;
use App\Support\CurrentHouse;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RoomTypeResource extends Resource
{
    use HouseMasterDataAccess;

    protected static ?string $model = RoomType::class;

    protected static ?string $slug = 'room-types';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'name_de';

    public static function getModelLabel(): string
    {
        return __('pms.room_type.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pms.room_type.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('pms.nav.room_types');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('pms.nav.group.master_data');
    }

    public static function getEloquentQuery(): Builder
    {
        return app(ListRoomTypesAction::class)->query(auth()->user(), (int) app(CurrentHouse::class)->house?->id);
    }

    public static function form(Schema $schema): Schema
    {
        // Eindeutigkeit prüft die Action, nicht Filament.
        return $schema->components([
            TextInput::make('code')->label(__('pms.room_type.fields.code'))->required()->maxLength(20),
            TextInput::make('name_de')->label(__('pms.common.name_de'))->required()->maxLength(255),
            TextInput::make('name_en')->label(__('pms.common.name_en'))->required()->maxLength(255),
            TextInput::make('max_occupancy')->label(__('pms.room_type.fields.max_occupancy'))
                ->required()->integer()->minValue(1)->maxValue(100),
            Toggle::make('is_dorm')->label(__('pms.room_type.fields.is_dorm')),
            // Optionen nur als Closure: vorher ist das Haus nicht verbunden. Zugeordnete inaktive bleiben wählbar.
            CheckboxList::make('amenity_ids')->label(__('pms.room_type.fields.amenities'))
                ->options(fn (?RoomType $record): array => Amenity::query()
                    ->where('is_active', true)
                    ->orWhereIn('id', $record?->amenities()->pluck('amenities.id') ?? [])
                    ->orderBy('name_de')->pluck('name_de', 'id')->all()),
            Toggle::make('is_active')->label(__('pms.common.active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label(__('pms.room_type.fields.code'))->searchable()->sortable(),
                TextColumn::make('name_de')->label(__('pms.common.name_de'))->searchable()->sortable(),
                TextColumn::make('max_occupancy')->label(__('pms.room_type.fields.max_occupancy'))->sortable(),
                TextColumn::make('is_active')->label(__('pms.common.status'))->badge()
                    ->formatStateUsing(fn (bool $state): string => __('pms.common.'.($state ? 'active' : 'inactive')))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->defaultSort('code')
            ->recordActions([
                EditAction::make()->label(__('pms.common.edit')),
                Action::make('toggleActive')
                    ->label(fn (RoomType $record): string => __('pms.common.'.($record->is_active ? 'deactivate' : 'activate')))
                    ->color('gray')
                    ->authorize(fn (RoomType $record): bool => self::canEdit($record))
                    ->action(fn (RoomType $record, ListRoomTypes $livewire) => app(SaveRoomType::class)->handle(
                        auth()->user(), $livewire->boundHouseId, ['is_active' => ! $record->is_active], $record->id,
                    )),
            ])
            ->toolbarActions([])
            ->emptyStateIcon('heroicon-o-squares-2x2')
            ->emptyStateHeading(__('pms.room_type.empty.heading'))
            ->emptyStateDescription(__('pms.room_type.empty.body'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoomTypes::route('/'),
            'create' => CreateRoomType::route('/create'),
            'edit' => EditRoomType::route('/{record}/edit'),
        ];
    }
}
