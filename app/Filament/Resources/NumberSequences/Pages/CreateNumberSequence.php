<?php

namespace App\Filament\Resources\NumberSequences\Pages;

use App\Actions\Numbering\SaveNumberSequence;
use App\Filament\Resources\NumberSequences\NumberSequenceResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateNumberSequence extends CreateRecord
{
    protected static string $resource = NumberSequenceResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.number_sequence_create');
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(SaveNumberSequence::class)->handle(auth()->user(), $data);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $k) => ['data.'.$k => $m])->all()
            );
        }
    }

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()->success()->title(__('pms.number_sequence.notifications.created'));
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label(__('pms.number_sequence.actions.submit'));
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label(__('pms.common.back_to_list'));
    }
}
