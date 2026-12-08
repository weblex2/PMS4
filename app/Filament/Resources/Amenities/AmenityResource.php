<?php

namespace App\Filament\Resources\Amenities;

use App\Actions\MasterData\ListAmenities as ListAmenitiesAction;
use App\Actions\MasterData\SaveAmenity;
use App\Filament\Concerns\HouseMasterDataAccess;
use App\Filament\Resources\Amenities\Pages\CreateAmenity;
use App\Filament\Resources\Amenities\Pages\EditAmenity;
use App\Filament\Resources\Amenities\Pages\ListAmenities;
use App\Models\House\Amenity;
use App\Support\CurrentHouse;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AmenityResource extends Resource
{
    use HouseMasterDataAccess;

    protected static ?string $model = Amenity::class;

    protected static ?string $slug = 'amenities';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-sparkles';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'name_de';

    public static function getModelLabel(): string
    {
        return __('pms.amenity.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pms.amenity.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('pms.nav.amenities');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('pms.nav.group.master_data');
    }

    public static function getEloquentQuery(): Builder
    {
        return app(ListAmenitiesAction::class)->query(auth()->user(), (int) app(CurrentHouse::class)->house?->id);
    }

    public static function form(Schema $schema): Schema
    {
        // Eindeutigkeit prüft die Action, nicht Filament.
        return $schema->components([
            TextInput::make('name_de')->label(__('pms.common.name_de'))->required()->maxLength(255),
            TextInput::make('name_en')->label(__('pms.common.name_en'))->required()->maxLength(255),
            Toggle::make('is_active')->label(__('pms.common.active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name_de')->label(__('pms.common.name_de'))->searchable()->sortable(),
                TextColumn::make('name_en')->label(__('pms.common.name_en'))->searchable()->sortable(),
                TextColumn::make('is_active')->label(__('pms.amenity.columns.status'))->badge()
                    ->formatStateUsing(fn (bool $state): string => __('pms.common.'.($state ? 'active' : 'inactive')))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->defaultSort('name_de')
            ->recordActions([
                EditAction::make()->label(__('pms.common.edit')),
                Action::make('toggleActive')
                    ->label(fn (Amenity $record): string => __('pms.common.'.($record->is_active ? 'deactivate' : 'activate')))
                    ->color('gray')
                    ->authorize(fn (Amenity $record): bool => self::canEdit($record))
                    ->action(fn (Amenity $record, ListAmenities $livewire) => app(SaveAmenity::class)->handle(
                        auth()->user(), $livewire->boundHouseId, ['is_active' => ! $record->is_active], $record->id,
                    )),
            ])
            ->toolbarActions([])
            ->emptyStateIcon('heroicon-o-sparkles')
            ->emptyStateHeading(__('pms.amenity.empty.heading'))
            ->emptyStateDescription(__('pms.amenity.empty.body'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAmenities::route('/'),
            'create' => CreateAmenity::route('/create'),
            'edit' => EditAmenity::route('/{record}/edit'),
        ];
    }
}
