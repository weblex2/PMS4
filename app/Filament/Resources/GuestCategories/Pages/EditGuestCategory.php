<?php

namespace App\Filament\Resources\GuestCategories\Pages;

use App\Actions\MasterData\SaveGuestCategory;
use App\Filament\Concerns\BoundToHouse;
use App\Filament\Resources\GuestCategories\GuestCategoryResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditGuestCategory extends EditRecord
{
    use BoundToHouse;

    protected static string $resource = GuestCategoryResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.guest_category_edit');
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(SaveGuestCategory::class)->handle(auth()->user(), $this->boundHouseId, $data, $record->getKey());
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $k) => ['data.'.$k => $m])->all()
            );
        }
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()->success()->title(__('pms.guest_category.notifications.saved'));
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label(__('pms.guest_category.actions.save'));
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label(__('pms.common.back_to_list'));
    }
}
