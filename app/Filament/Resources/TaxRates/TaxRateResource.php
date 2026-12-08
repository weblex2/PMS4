<?php

namespace App\Filament\Resources\TaxRates;

use App\Actions\MasterData\ListTaxRates as ListTaxRatesAction;
use App\Actions\MasterData\SaveTaxRate;
use App\Filament\Concerns\HouseMasterDataAccess;
use App\Filament\Resources\TaxRates\Pages\CreateTaxRate;
use App\Filament\Resources\TaxRates\Pages\EditTaxRate;
use App\Filament\Resources\TaxRates\Pages\ListTaxRates;
use App\Filament\Resources\TaxRates\RelationManagers\ValuesRelationManager;
use App\Models\House\TaxRate;
use App\Support\CurrentHouse;
use App\Support\MasterData\HouseDate;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TaxRateResource extends Resource
{
    use HouseMasterDataAccess;

    protected static ?string $model = TaxRate::class;

    protected static ?string $slug = 'tax-rates';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?int $navigationSort = 40;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('pms.tax_rate.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pms.tax_rate.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('pms.nav.tax_rates');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('pms.nav.group.master_data');
    }

    public static function getEloquentQuery(): Builder
    {
        return app(ListTaxRatesAction::class)->query(auth()->user(), (int) app(CurrentHouse::class)->house?->id);
    }

    public static function form(Schema $schema): Schema
    {
        // Eindeutigkeit und Werteregeln prüft die Action. Weitere Werte pflegt der RelationManager.
        return $schema->components([
            TextInput::make('name')->label(__('pms.tax_rate.fields.name'))->required()->maxLength(50),
            Toggle::make('is_active')->label(__('pms.common.active'))->default(true),
            DatePicker::make('valid_from')->label(__('pms.tax_rate.fields.valid_from'))->required()->visibleOn('create'),
            TextInput::make('rate')->label(__('pms.tax_rate.fields.rate'))->required()->numeric()->visibleOn('create'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('pms.tax_rate.fields.name'))->searchable()->sortable(),
                TextColumn::make('current')->label(__('pms.tax_rate.fields.current'))
                    ->state(fn (TaxRate $record): ?string => $record->rateOn(HouseDate::today()))
                    ->suffix(' %')->placeholder('–'),
                TextColumn::make('is_active')->label(__('pms.common.status'))->badge()
                    ->formatStateUsing(fn (bool $state): string => __('pms.common.'.($state ? 'active' : 'inactive')))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make()->label(__('pms.common.edit')),
                Action::make('toggleActive')
                    ->label(fn (TaxRate $record): string => __('pms.common.'.($record->is_active ? 'deactivate' : 'activate')))
                    ->color('gray')
                    ->authorize(fn (TaxRate $record): bool => self::canEdit($record))
                    ->action(fn (TaxRate $record, ListTaxRates $livewire) => app(SaveTaxRate::class)->handle(
                        auth()->user(), $livewire->boundHouseId, ['is_active' => ! $record->is_active], $record->id,
                    )),
            ])
            ->toolbarActions([])
            ->emptyStateIcon('heroicon-o-receipt-percent')
            ->emptyStateHeading(__('pms.tax_rate.empty.heading'))
            ->emptyStateDescription(__('pms.tax_rate.empty.body'));
    }

    public static function getRelations(): array
    {
        return [ValuesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTaxRates::route('/'),
            'create' => CreateTaxRate::route('/create'),
            'edit' => EditTaxRate::route('/{record}/edit'),
        ];
    }
}
