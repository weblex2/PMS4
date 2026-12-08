<?php

namespace App\Filament\Resources\GuestCategories;

use App\Actions\MasterData\ListGuestCategories as ListGuestCategoriesAction;
use App\Actions\MasterData\SaveGuestCategory;
use App\Filament\Concerns\HouseMasterDataAccess;
use App\Filament\Resources\GuestCategories\Pages\CreateGuestCategory;
use App\Filament\Resources\GuestCategories\Pages\EditGuestCategory;
use App\Filament\Resources\GuestCategories\Pages\ListGuestCategories;
use App\Models\House\GuestCategory;
use App\Support\CurrentHouse;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class GuestCategoryResource extends Resource
{
    use HouseMasterDataAccess;

    protected static ?string $model = GuestCategory::class;

    protected static ?string $slug = 'guest-categories';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?int $navigationSort = 50;

    public static function getRecordTitle(?Model $record): ?string
    {
        return $record?->localizedName();
    }

    public static function getModelLabel(): string
    {
        return __('pms.guest_category.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pms.guest_category.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('pms.nav.guest_categories');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('pms.nav.group.master_data');
    }

    public static function getEloquentQuery(): Builder
    {
        return app(ListGuestCategoriesAction::class)->query(auth()->user(), (int) app(CurrentHouse::class)->house?->id);
    }

    public static function form(Schema $schema): Schema
    {
        // Eindeutigkeit prüft die Action, nicht Filament.
        return $schema->components([
            TextInput::make('name_de')->label(__('pms.common.name_de'))->required()->maxLength(255),
            TextInput::make('name_en')->label(__('pms.common.name_en'))->required()->maxLength(255),
            TextInput::make('age_from')->label(__('pms.guest_category.fields.age_from'))->integer(),
            TextInput::make('age_to')->label(__('pms.guest_category.fields.age_to'))->integer(),
            Toggle::make('is_companion')->label(__('pms.guest_category.fields.is_companion')),
            Toggle::make('is_active')->label(__('pms.common.active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('pms.guest_category.fields.name'))
                    ->state(fn (GuestCategory $record): string => $record->localizedName())
                    ->searchable(['name_de', 'name_en'])
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('name_'.(app()->getLocale() === 'en' ? 'en' : 'de'), $direction)),
                TextColumn::make('age_from')->label(__('pms.guest_category.fields.age_from'))->placeholder('–'),
                TextColumn::make('age_to')->label(__('pms.guest_category.fields.age_to'))->placeholder('–'),
                IconColumn::make('is_companion')->label(__('pms.guest_category.fields.is_companion'))->boolean(),
                TextColumn::make('is_active')->label(__('pms.common.status'))->badge()
                    ->formatStateUsing(fn (bool $state): string => __('pms.common.'.($state ? 'active' : 'inactive')))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make()->label(__('pms.common.edit')),
                Action::make('toggleActive')
                    ->label(fn (GuestCategory $record): string => __('pms.common.'.($record->is_active ? 'deactivate' : 'activate')))
                    ->color('gray')
                    ->authorize(fn (GuestCategory $record): bool => self::canEdit($record))
                    ->action(fn (GuestCategory $record, ListGuestCategories $livewire) => app(SaveGuestCategory::class)->handle(
                        auth()->user(), $livewire->boundHouseId, ['is_active' => ! $record->is_active], $record->id,
                    )),
            ])
            ->toolbarActions([])
            ->emptyStateIcon('heroicon-o-user-group')
            ->emptyStateHeading(__('pms.guest_category.empty.heading'))
            ->emptyStateDescription(__('pms.guest_category.empty.body'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGuestCategories::route('/'),
            'create' => CreateGuestCategory::route('/create'),
            'edit' => EditGuestCategory::route('/{record}/edit'),
        ];
    }
}
