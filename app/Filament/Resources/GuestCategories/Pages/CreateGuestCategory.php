<?php

namespace App\Filament\Resources\GuestCategories\Pages;

use App\Actions\MasterData\SaveGuestCategory;
use App\Filament\Concerns\BoundToHouse;
use App\Filament\Resources\GuestCategories\GuestCategoryResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateGuestCategory extends CreateRecord
{
    use BoundToHouse;

    protected static string $resource = GuestCategoryResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.guest_category_create');
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(SaveGuestCategory::class)->handle(auth()->user(), $this->boundHouseId, $data);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $k) => ['data.'.$k => $m])->all()
            );
        }
    }

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()->success()->title(__('pms.guest_category.notifications.created'));
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label(__('pms.guest_category.actions.submit'));
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label(__('pms.common.back_to_list'));
    }
}
