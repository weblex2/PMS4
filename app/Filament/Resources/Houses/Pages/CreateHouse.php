<?php

namespace App\Filament\Resources\Houses\Pages;

use App\Exceptions\HouseProvisioningFailed;
use App\Filament\Resources\Houses\HouseResource;
use App\Models\House;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateHouse extends CreateRecord
{
    protected static string $resource = HouseResource::class;

    protected static bool $canCreateAnother = false;

    private bool $provisioningFailed = false;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.house_create');
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(\App\Actions\Houses\CreateHouse::class)->handle(auth()->user(), $data);
        } catch (HouseProvisioningFailed $e) {
            $this->provisioningFailed = true;

            Notification::make()
                ->title(__('pms.house.notifications.failed.title'))
                ->body(__('pms.house.notifications.failed.body'))
                ->danger()
                ->persistent()
                ->send();

            return $e->house;
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $k) => ['data.'.$k => $m])->all()
            );
        }
    }

    protected function getCreatedNotification(): ?Notification
    {
        if ($this->provisioningFailed) {
            return null;
        }

        /** @var House $house */
        $house = $this->getRecord();

        return Notification::make()
            ->success()
            ->title(__('pms.house.notifications.created.title'))
            ->body(__('pms.house.notifications.created.body', ['name' => $house->name]));
    }

    protected function getRedirectUrl(): string
    {
        if ($this->provisioningFailed) {
            return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
        }

        return parent::getRedirectUrl();
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label(__('pms.house.actions.create'));
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label(__('pms.common.back_to_list'));
    }
}
