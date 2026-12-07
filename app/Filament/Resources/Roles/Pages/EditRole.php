<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Actions\Rights\UpdateRole;
use App\Filament\Resources\Roles\AccessRoleResource;
use App\Filament\Resources\Roles\Schemas\RoleForm;
use App\Filament\Resources\Roles\Tables\RolesTable;
use App\Models\AccessRole;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditRole extends EditRecord
{
    protected static string $resource = AccessRoleResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.role_edit');
    }

    protected function getHeaderActions(): array
    {
        return [
            RolesTable::copyAction(),
            RolesTable::deleteAction()->outlined(),
        ];
    }

    /** @param array<string, mixed> $data */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var AccessRole $role */
        $role = $this->getRecord();
        $data['permissions'] = RoleForm::groupPermissions($role->permissionKeys());
        $data['grants_rights'] = $role->grantTargetIds('rights');
        $data['grants_assign'] = $role->grantTargetIds('assign');

        return $data;
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var AccessRole $record */
        try {
            return app(UpdateRole::class)->handle(auth()->user(), $record, RoleForm::toActionData($data));
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $k) => ['data.'.$k => $m])->all()
            );
        }
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()->success()
            ->title(__('pms.role.notifications.saved.title'))
            ->body(__('pms.role.notifications.saved.body'));
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label(__('pms.role.actions.save'));
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label(__('pms.common.back_to_list'));
    }
}
