<?php

namespace App\Filament\Resources\TaxRates\RelationManagers;

use App\Actions\MasterData\DeleteTaxRateValue;
use App\Actions\MasterData\SetTaxRateValue;
use App\Filament\Concerns\BoundToHouse;
use App\Filament\Resources\TaxRates\TaxRateResource;
use App\Models\House\TaxRateValue;
use App\Support\MasterData\HouseDate;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class ValuesRelationManager extends RelationManager
{
    use BoundToHouse;

    protected static string $relationship = 'values';

    // Sofort laden: die Hausbindung entsteht beim Mount der Seite.
    protected static bool $isLazy = false;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('pms.tax_rate.values');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return TaxRateResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        $mayEdit = fn (): bool => TaxRateResource::canEdit($this->getOwnerRecord());

        return $table
            ->columns([
                TextColumn::make('valid_from')->label(__('pms.tax_rate.fields.valid_from'))->date('d.m.Y'),
                TextColumn::make('rate')->label(__('pms.tax_rate.fields.rate')),
            ])
            ->defaultSort('valid_from', 'desc')
            ->headerActions([
                Action::make('setValue')
                    ->label(__('pms.tax_rate.actions.set_value'))
                    ->authorize($mayEdit)
                    ->schema([
                        DatePicker::make('valid_from')->label(__('pms.tax_rate.fields.valid_from'))->required(),
                        TextInput::make('rate')->label(__('pms.tax_rate.fields.rate'))->required()->numeric(),
                    ])
                    ->successNotificationTitle(__('pms.tax_rate.notifications.value_set'))
                    ->action(function (array $data, Action $action): void {
                        try {
                            app(SetTaxRateValue::class)->handle(
                                auth()->user(), $this->boundHouseId, $this->getOwnerRecord()->getKey(), $data,
                            );
                        } catch (ValidationException $e) {
                            // Fehler der Action am Feld im Dialog anzeigen.
                            $index = array_key_last($this->mountedActions);

                            throw ValidationException::withMessages(
                                collect($e->errors())->mapWithKeys(fn ($m, $k) => ["mountedActions.{$index}.data.{$k}" => $m])->all()
                            );
                        }

                        $action->success();
                    }),
            ])
            ->recordActions([
                Action::make('deleteValue')
                    ->label(__('pms.tax_rate.actions.delete_value'))
                    ->color('danger')
                    ->authorize($mayEdit)
                    // Dieselben Verbote erzwingt die Action; hier nur ausblenden.
                    ->visible(fn (TaxRateValue $record): bool => $record->valid_from->toDateString() > HouseDate::today()->toDateString()
                        && $this->getOwnerRecord()->values()->count() > 1)
                    ->requiresConfirmation()
                    ->modalHeading(__('pms.tax_rate.modal.heading'))
                    ->modalDescription(__('pms.tax_rate.modal.body'))
                    ->modalSubmitActionLabel(__('pms.tax_rate.actions.delete_value'))
                    ->modalCancelActionLabel(__('pms.tax_rate.modal.cancel'))
                    ->successNotificationTitle(__('pms.tax_rate.notifications.value_deleted'))
                    ->action(function (TaxRateValue $record, Action $action): void {
                        app(DeleteTaxRateValue::class)->handle(
                            auth()->user(), $this->boundHouseId, $this->getOwnerRecord()->getKey(), $record->id,
                        );

                        $action->success();
                    }),
            ])
            ->toolbarActions([])
            ->paginated(false);
    }
}
