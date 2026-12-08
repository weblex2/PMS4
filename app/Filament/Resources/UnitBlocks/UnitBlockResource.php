<?php

namespace App\Filament\Resources\UnitBlocks;

use App\Actions\Inventory\DeleteUnitBlock;
use App\Actions\Inventory\ListUnitBlocks as ListUnitBlocksAction;
use App\Filament\Concerns\HouseMasterDataAccess;
use App\Filament\Resources\UnitBlocks\Pages\CreateUnitBlock;
use App\Filament\Resources\UnitBlocks\Pages\EditUnitBlock;
use App\Filament\Resources\UnitBlocks\Pages\ListUnitBlocks;
use App\Models\House\Unit;
use App\Models\House\UnitBlock;
use App\Support\CurrentHouse;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class UnitBlockResource extends Resource
{
    use HouseMasterDataAccess;

    protected static ?string $model = UnitBlock::class;

    protected static ?string $slug = 'unit-blocks';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-no-symbol';

    protected static ?int $navigationSort = 40;

    // Sperren haben ein eigenes Recht (units.block), masterdata.manage genügt nicht.
    public static function getViewAnyAuthorizationResponse(): Response
    {
        return self::houseRight('units.block', 'masterdata.view');
    }

    public static function getViewAuthorizationResponse(Model $record): Response
    {
        return self::houseRight('units.block', 'masterdata.view');
    }

    public static function getCreateAuthorizationResponse(): Response
    {
        return self::houseRight('units.block');
    }

    public static function getEditAuthorizationResponse(Model $record): Response
    {
        return self::houseRight('units.block');
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return self::houseRight('units.block');
    }

    public static function getModelLabel(): string
    {
        return __('pms.unit_block.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pms.unit_block.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('pms.nav.unit_blocks');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('pms.nav.group.master_data');
    }

    public static function getEloquentQuery(): Builder
    {
        return app(ListUnitBlocksAction::class)
            ->query(auth()->user(), (int) app(CurrentHouse::class)->house?->id)
            ->with('unit.room');
    }

    public static function unitLabel(Unit $unit): string
    {
        return __('pms.unit_block.unit.'.$unit->kind, ['room' => $unit->room->number, 'bed' => $unit->label]);
    }

    public static function form(Schema $schema): Schema
    {
        // Zeitraum und Überlappung prüft die Action.
        return $schema->components([
            Select::make('unit_id')->label(__('pms.unit_block.fields.unit'))->required()->searchable()
                ->options(fn (?UnitBlock $record): array => Unit::query()
                    ->bookable()
                    ->orWhere('id', $record?->unit_id)
                    ->with('room')->get()
                    ->mapWithKeys(fn (Unit $unit): array => [$unit->id => self::unitLabel($unit)])
                    ->sort(SORT_NATURAL)->all()),
            Select::make('kind')->label(__('pms.unit_block.fields.kind'))->required()
                ->options(fn (): array => __('pms.unit_block.kinds')),
            DatePicker::make('starts_on')->label(__('pms.unit_block.fields.starts_on'))->required(),
            DatePicker::make('ends_on')->label(__('pms.unit_block.fields.ends_on'))->required()
                ->helperText(__('pms.unit_block.helper.ends_on')),
            Textarea::make('reason')->label(__('pms.unit_block.fields.reason'))->required()->maxLength(500)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('unit')->label(__('pms.unit_block.fields.unit'))
                    ->state(fn (UnitBlock $record): string => self::unitLabel($record->unit)),
                TextColumn::make('kind')->label(__('pms.unit_block.fields.kind'))->badge()
                    ->formatStateUsing(fn (string $state): string => __('pms.unit_block.kinds.'.$state)),
                TextColumn::make('starts_on')->label(__('pms.unit_block.fields.starts_on'))->date('d.m.Y')->sortable(),
                TextColumn::make('ends_on')->label(__('pms.unit_block.fields.ends_on'))->date('d.m.Y')->sortable(),
                TextColumn::make('reason')->label(__('pms.unit_block.fields.reason'))->limit(60),
            ])
            ->defaultSort('starts_on', 'desc')
            ->recordActions([
                EditAction::make()->label(__('pms.common.edit')),
                DeleteAction::make()
                    ->label(__('pms.unit_block.actions.lift'))
                    ->requiresConfirmation()
                    ->modalHeading(__('pms.unit_block.modal.heading'))
                    ->modalDescription(__('pms.unit_block.modal.body'))
                    ->modalSubmitActionLabel(__('pms.unit_block.actions.lift'))
                    ->modalCancelActionLabel(__('pms.unit_block.modal.cancel'))
                    ->successNotificationTitle(__('pms.unit_block.notifications.lifted'))
                    ->using(function (UnitBlock $record, ListUnitBlocks $livewire): bool {
                        app(DeleteUnitBlock::class)->handle(auth()->user(), $livewire->boundHouseId, $record->id);

                        return true;
                    }),
            ])
            ->toolbarActions([])
            ->emptyStateIcon('heroicon-o-no-symbol')
            ->emptyStateHeading(__('pms.unit_block.empty.heading'))
            ->emptyStateDescription(__('pms.unit_block.empty.body'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUnitBlocks::route('/'),
            'create' => CreateUnitBlock::route('/create'),
            'edit' => EditUnitBlock::route('/{record}/edit'),
        ];
    }
}
