<?php

namespace App\Filament\Resources\Languages\Pages;

use App\Actions\I18n\SaveLanguage;
use App\Filament\Resources\Languages\LanguageResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditLanguage extends EditRecord
{
    protected static string $resource = LanguageResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.language_edit');
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        unset($data['code']);

        try {
            return app(SaveLanguage::class)->handle(auth()->user(), $data, $record->getKey());
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $k) => ['data.'.$k => $m])->all()
            );
        }
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()->success()->title(__('pms.languages.notifications.saved'));
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label(__('pms.languages.actions.save'));
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label(__('pms.common.back_to_list'));
    }
}
