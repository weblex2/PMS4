<?php

namespace App\Filament\Resources\Rooms\RelationManagers;

use App\Actions\Inventory\AddBed;
use App\Actions\Inventory\UpdateUnit;
use App\Filament\Concerns\BoundToHouse;
use App\Filament\Resources\Rooms\RoomResource;
use App\Models\House\Unit;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class BedsRelationManager extends RelationManager
{
    use BoundToHouse;

    protected static string $relationship = 'beds';

    // Sofort laden: die Hausbindung entsteht beim Mount der Seite.
    protected static bool $isLazy = false;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('pms.bed.plural');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return RoomResource::canViewAny() && ($ownerRecord->roomType->is_dorm || $ownerRecord->beds()->exists());
    }

    public function table(Table $table): Table
    {
        $mayEdit = fn (): bool => RoomResource::canEdit($this->getOwnerRecord());

        return $table
            ->columns([
                TextColumn::make('label')->label(__('pms.bed.fields.label')),
                TextColumn::make('is_active')->label(__('pms.common.status'))->badge()
                    ->formatStateUsing(fn (bool $state): string => __('pms.common.'.($state ? 'active' : 'inactive')))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->defaultSort('label')
            ->headerActions([
                Action::make('addBed')
                    ->label(__('pms.bed.actions.create'))
                    ->authorize($mayEdit)
                    ->visible(fn (): bool => $this->getOwnerRecord()->roomType->is_dorm)
                    ->schema([$this->labelField()])
                    ->action(fn (array $data) => $this->inForm(fn () => app(AddBed::class)->handle(
                        auth()->user(), $this->boundHouseId, $this->getOwnerRecord()->getKey(), $data,
                    ))),
            ])
            ->recordActions([
                Action::make('renameBed')
                    ->label(__('pms.common.edit'))
                    ->authorize($mayEdit)
                    ->fillForm(fn (Unit $record): array => ['label' => $record->label])
                    ->schema([$this->labelField()])
                    ->action(fn (Unit $record, array $data) => $this->inForm(fn () => app(UpdateUnit::class)->handle(
                        auth()->user(), $this->boundHouseId, $record->id, $data,
                    ))),
                Action::make('toggleActive')
                    ->label(fn (Unit $record): string => __('pms.common.'.($record->is_active ? 'deactivate' : 'activate')))
                    ->color('gray')
                    ->authorize($mayEdit)
                    // Ein Bett in einem Zimmer ohne Schlafsaal-Typ lässt sich nicht reaktivieren.
                    ->visible(fn (Unit $record): bool => $record->is_active || $this->getOwnerRecord()->roomType->is_dorm)
                    ->action(fn (Unit $record) => app(UpdateUnit::class)->handle(
                        auth()->user(), $this->boundHouseId, $record->id, ['is_active' => ! $record->is_active],
                    )),
            ])
            ->toolbarActions([])
            ->emptyStateHeading(__('pms.bed.empty.heading'))
            ->emptyStateDescription(__('pms.bed.empty.body'));
    }

    private function labelField(): TextInput
    {
        return TextInput::make('label')->label(__('pms.bed.fields.label'))->required()->maxLength(30);
    }

    /** Fehler der Action am Feld im Dialog anzeigen. */
    private function inForm(Closure $call): void
    {
        try {
            $call();
        } catch (ValidationException $e) {
            $index = array_key_last($this->mountedActions);

            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $k) => ["mountedActions.{$index}.data.{$k}" => $m])->all()
            );
        }
    }
}
