<?php

namespace App\Filament\Resources\MealTypes\Pages;

use App\Actions\MasterData\SaveMealType;
use App\Filament\Concerns\BoundToHouse;
use App\Filament\Resources\MealTypes\MealTypeResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditMealType extends EditRecord
{
    use BoundToHouse;

    protected static string $resource = MealTypeResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.meal_type_edit');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['component_ids'] = $this->getRecord()->components()->pluck('meal_types.id')->all();

        return $data;
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(SaveMealType::class)->handle(auth()->user(), $this->boundHouseId, $data, $record->getKey());
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $k) => ['data.'.$k => $m])->all()
            );
        }
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()->success()->title(__('pms.meal_type.notifications.saved'));
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label(__('pms.meal_type.actions.save'));
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label(__('pms.common.back_to_list'));
    }
}
