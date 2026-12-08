<?php

namespace App\Filament\Resources\MealTypes;

use App\Actions\MasterData\ListMealTypes as ListMealTypesAction;
use App\Actions\MasterData\SaveMealType;
use App\Filament\Concerns\HouseMasterDataAccess;
use App\Filament\Resources\MealTypes\Pages\CreateMealType;
use App\Filament\Resources\MealTypes\Pages\EditMealType;
use App\Filament\Resources\MealTypes\Pages\ListMealTypes;
use App\Models\House\MealType;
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
use Illuminate\Database\Eloquent\Model;

class MealTypeResource extends Resource
{
    use HouseMasterDataAccess;

    protected static ?string $model = MealType::class;

    protected static ?string $slug = 'meal-types';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cake';

    protected static ?int $navigationSort = 45;

    public static function getRecordTitle(?Model $record): ?string
    {
        return $record?->localizedName();
    }

    public static function getModelLabel(): string
    {
        return __('pms.meal_type.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pms.meal_type.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('pms.nav.meal_types');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('pms.nav.group.master_data');
    }

    public static function getEloquentQuery(): Builder
    {
        return app(ListMealTypesAction::class)->query(auth()->user(), (int) app(CurrentHouse::class)->house?->id);
    }

    public static function form(Schema $schema): Schema
    {
        // Eindeutigkeit prüft die Action, nicht Filament.
        return $schema->components([
            TextInput::make('code')->label(__('pms.meal_type.fields.code'))->required()->maxLength(20),
            TextInput::make('name_de')->label(__('pms.common.name_de'))->required()->maxLength(255),
            TextInput::make('name_en')->label(__('pms.common.name_en'))->required()->maxLength(255),
            // Optionen nur als Closure: vorher ist das Haus nicht verbunden. Zugeordnete bleiben wählbar.
            CheckboxList::make('component_ids')->label(__('pms.meal_type.fields.components'))
                ->options(function (?MealType $record): array {
                    $assigned = $record?->components()->pluck('meal_types.id')->all() ?? [];

                    return MealType::query()
                        ->where(fn (Builder $query) => $query->where('is_active', true)->whereDoesntHave('components')->orWhereIn('id', $assigned))
                        ->when($record, fn (Builder $query) => $query->whereKeyNot($record->id))
                        ->orderBy('id')->get()
                        ->mapWithKeys(fn (MealType $type): array => [$type->id => $type->localizedName()])->all();
                }),
            Toggle::make('is_active')->label(__('pms.common.active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label(__('pms.meal_type.fields.code'))->searchable()->sortable(),
                TextColumn::make('name')->label(__('pms.meal_type.fields.name'))
                    ->state(fn (MealType $record): string => $record->localizedName())
                    ->searchable(['name_de', 'name_en'])
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('name_'.(app()->getLocale() === 'en' ? 'en' : 'de'), $direction)),
                TextColumn::make('components')->label(__('pms.meal_type.fields.components'))
                    ->state(fn (MealType $record): string => $record->components->map->localizedName()->implode(', '))
                    ->placeholder('–'),
                TextColumn::make('is_active')->label(__('pms.common.status'))->badge()
                    ->formatStateUsing(fn (bool $state): string => __('pms.common.'.($state ? 'active' : 'inactive')))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->defaultSort('code')
            ->recordActions([
                EditAction::make()->label(__('pms.common.edit')),
                Action::make('toggleActive')
                    ->label(fn (MealType $record): string => __('pms.common.'.($record->is_active ? 'deactivate' : 'activate')))
                    ->color('gray')
                    ->authorize(fn (MealType $record): bool => self::canEdit($record))
                    ->action(fn (MealType $record, ListMealTypes $livewire) => app(SaveMealType::class)->handle(
                        auth()->user(), $livewire->boundHouseId, ['is_active' => ! $record->is_active], $record->id,
                    )),
            ])
            ->toolbarActions([])
            ->emptyStateIcon('heroicon-o-cake')
            ->emptyStateHeading(__('pms.meal_type.empty.heading'))
            ->emptyStateDescription(__('pms.meal_type.empty.body'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMealTypes::route('/'),
            'create' => CreateMealType::route('/create'),
            'edit' => EditMealType::route('/{record}/edit'),
        ];
    }
}
