<?php

namespace App\Filament\Resources\MealTypes\Pages;

use App\Actions\MasterData\SaveMealType;
use App\Filament\Concerns\BoundToHouse;
use App\Filament\Resources\MealTypes\MealTypeResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateMealType extends CreateRecord
{
    use BoundToHouse;

    protected static string $resource = MealTypeResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.meal_type_create');
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(SaveMealType::class)->handle(auth()->user(), $this->boundHouseId, $data);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $k) => ['data.'.$k => $m])->all()
            );
        }
    }

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()->success()->title(__('pms.meal_type.notifications.created'));
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label(__('pms.meal_type.actions.submit'));
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label(__('pms.common.back_to_list'));
    }
}
