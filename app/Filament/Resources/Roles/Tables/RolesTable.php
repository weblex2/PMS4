<?php

namespace App\Filament\Resources\Roles\Tables;

use App\Actions\Rights\CreateRole;
use App\Actions\Rights\DeleteRole;
use App\Filament\Resources\Roles\AccessRoleResource;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Models\AccessRole;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class RolesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withUsageCounts())
            ->columns([
                TextColumn::make('name')->label(__('pms.role.columns.name'))->searchable()->sortable()->weight(FontWeight::SemiBold),
                TextColumn::make('rights_count')->label(__('pms.role.columns.rights_count')),
                TextColumn::make('assignments_count')->label(__('pms.role.columns.assignments'))->sortable(),
                self::grantColumn('rights'),
                self::grantColumn('assign'),
            ])
            ->defaultSort('name')
            ->paginationPageOptions([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->recordActions([
                EditAction::make()->label(__('pms.common.edit')),
                self::copyAction(),
                self::deleteAction(),
            ])
            ->toolbarActions([])
            ->emptyStateIcon('heroicon-o-shield-check')
            ->emptyStateHeading(__('pms.role.empty.heading'))
            ->emptyStateDescription(__('pms.role.empty.body'))
            ->emptyStateActions([CreateAction::make()->label(__('pms.role.actions.create'))]);
    }

    /** @param 'rights'|'assign' $kind */
    private static function grantColumn(string $kind): TextColumn
    {
        return TextColumn::make("grants_{$kind}")->label(__("pms.role.columns.grants_{$kind}"))
            ->badge()->color('gray')
            ->state(function (AccessRole $record) use ($kind): array {
                $names = AccessRole::query()->whereKey($record->grantTargetIds($kind))->orderBy('name')->pluck('name');
                $shown = $names->take(3)->all();
                if ($names->count() > 3) {
                    $shown[] = '+'.($names->count() - 3);
                }

                return $shown;
            });
    }

    public static function copyAction(): Action
    {
        return Action::make('copy')->label(__('pms.role.actions.copy'))->color('gray')
            ->authorize(fn (): bool => AccessRoleResource::canCreate())
            ->requiresConfirmation()
            ->modalHeading(__('pms.role.modal.copy.heading'))
            ->modalDescription(fn (AccessRole $record): string => __('pms.role.modal.copy.body', ['name' => $record->name]))
            ->schema([
                TextInput::make('name')->label(__('pms.role.fields.copy_name'))->required()->trim()->maxLength(50)
                    ->unique(AccessRole::class, 'name', ignoreRecord: false)
                    ->validationMessages([
                        'unique' => __('validation.custom.role.name.unique'),
                        'max' => __('validation.custom.role.name.max'),
                    ]),
            ])
            ->modalSubmitActionLabel(__('pms.role.modal.copy.confirm'))
            ->modalCancelActionLabel(__('pms.role.modal.copy.cancel'))
            ->action(function (AccessRole $record, array $data): void {
                $copy = app(CreateRole::class)->handle(auth()->user(), ['name' => $data['name'], 'copy_from' => $record->id]);

                Notification::make()->success()
                    ->title(__('pms.role.notifications.copied.title'))
                    ->body(__('pms.role.notifications.copied.body', ['name' => e($copy->name), 'source' => e($record->name)]))
                    ->send();
            });
    }

    /** Eigene Action statt DeleteAction: gelöscht wird nur über DeleteRole. */
    public static function deleteAction(): Action
    {
        return Action::make('delete')->label(__('pms.role.actions.delete'))->color('danger')
            ->authorize(fn (AccessRole $record): bool => AccessRoleResource::canDelete($record))
            ->requiresConfirmation()
            // Zugewiesene Rolle: ohne Rückfrage direkt die Begründung zeigen.
            ->modalHidden(fn (AccessRole $record): bool => $record->isAssigned())
            ->modalHeading(__('pms.role.modal.delete.heading'))
            ->modalDescription(fn (AccessRole $record): string => __('pms.role.modal.delete.body', ['name' => $record->name]))
            ->modalSubmitActionLabel(__('pms.role.modal.delete.confirm'))
            ->modalCancelActionLabel(__('pms.role.modal.delete.cancel'))
            ->action(function (AccessRole $record, Component $livewire): void {
                try {
                    app(DeleteRole::class)->handle(auth()->user(), $record);
                } catch (ValidationException $e) {
                    Notification::make()->danger()->persistent()
                        ->title(__('pms.role.notifications.in_use.title'))
                        ->body(e($e->errors()['role'][0]))
                        ->send();

                    return;
                }

                if ($livewire instanceof EditRole) {
                    $livewire->redirect(AccessRoleResource::getUrl('index'));
                }
            });
    }
}
