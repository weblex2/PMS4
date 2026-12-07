<?php

namespace App\Filament\Resources\Users\Pages;

use App\Actions\Users\UpdateUser;
use App\Enums\Role;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.user_edit');
    }

    /** Kein Löschen: Benutzer werden in der Liste deaktiviert. */
    protected function getHeaderActions(): array
    {
        return [];
    }

    /** @param array<string, mixed> $data */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var User $user */
        $user = $this->getRecord();
        $data['roles'] = $user->getRoleNames()->values()->all();
        $data['houses'] = $user->houses()->pluck('houses.id')->all();

        return $data;
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $record */
        // Deaktivierte Felder werden nicht dehydriert: fehlende Werte aus dem Datensatz ergänzen.
        if (! array_key_exists('is_active', $data)) {
            $data['is_active'] = (bool) $record->is_active;
        }
        if (isset($data['password'])) {
            $data['password_confirmation'] = $data['password'];
        }

        try {
            return app(UpdateUser::class)->handle(auth()->user(), $record, $data);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $k) => ['data.'.$k => $m])->all()
            );
        }
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()->success()->title(__('pms.user.notifications.saved.title'));
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label(__('pms.user.actions.save'));
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label(__('pms.common.back_to_list'));
    }
}
