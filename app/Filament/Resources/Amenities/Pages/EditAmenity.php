<?php

namespace App\Filament\Resources\Amenities\Pages;

use App\Actions\MasterData\SaveAmenity;
use App\Filament\Concerns\BoundToHouse;
use App\Filament\Resources\Amenities\AmenityResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditAmenity extends EditRecord
{
    use BoundToHouse;

    protected static string $resource = AmenityResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.amenity_edit');
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(SaveAmenity::class)->handle(auth()->user(), $this->boundHouseId, $data, $record->getKey());
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $k) => ['data.'.$k => $m])->all()
            );
        }
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()->success()->title(__('pms.amenity.notifications.saved'));
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label(__('pms.amenity.actions.save'));
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label(__('pms.common.back_to_list'));
    }
}
