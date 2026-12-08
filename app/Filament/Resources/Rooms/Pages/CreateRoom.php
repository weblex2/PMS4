<?php

namespace App\Filament\Resources\Rooms\Pages;

use App\Actions\Inventory\SaveRoom;
use App\Filament\Concerns\BoundToHouse;
use App\Filament\Resources\Rooms\RoomResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateRoom extends CreateRecord
{
    use BoundToHouse;

    protected static string $resource = RoomResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.room_create');
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(SaveRoom::class)->handle(auth()->user(), $this->boundHouseId, $data);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $k) => ['data.'.$k => $m])->all()
            );
        }
    }

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()->success()->title(__('pms.room.notifications.created'));
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label(__('pms.room.actions.submit'));
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label(__('pms.common.back_to_list'));
    }
}
