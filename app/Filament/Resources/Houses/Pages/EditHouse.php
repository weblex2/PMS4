<?php

namespace App\Filament\Resources\Houses\Pages;

use App\Actions\Houses\UpdateHouse;
use App\Filament\Resources\Houses\HouseResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditHouse extends EditRecord
{
    protected static string $resource = HouseResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.house_edit');
    }

    /** Kein Löschen: Häuser werden in der Liste deaktiviert (D-10). */
    protected function getHeaderActions(): array
    {
        return [];
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(UpdateHouse::class)->handle(auth()->user(), $record, $data);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $k) => ['data.'.$k => $m])->all()
            );
        }
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()->success()->title(__('pms.house.notifications.saved.title'));
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label(__('pms.house.actions.save'));
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label(__('pms.common.back_to_list'));
    }
}
