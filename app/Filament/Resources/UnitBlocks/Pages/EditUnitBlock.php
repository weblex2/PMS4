<?php

namespace App\Filament\Resources\UnitBlocks\Pages;

use App\Actions\Inventory\SaveUnitBlock;
use App\Filament\Concerns\BoundToHouse;
use App\Filament\Resources\UnitBlocks\UnitBlockResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditUnitBlock extends EditRecord
{
    use BoundToHouse;

    protected static string $resource = UnitBlockResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.unit_block_edit');
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(SaveUnitBlock::class)->handle(auth()->user(), $this->boundHouseId, $data, $record->getKey());
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $k) => ['data.'.$k => $m])->all()
            );
        }
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()->success()->title(__('pms.unit_block.notifications.saved'));
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label(__('pms.unit_block.actions.save'));
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label(__('pms.common.back_to_list'));
    }
}
