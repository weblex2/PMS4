<?php

namespace App\Filament\Resources\ArticleGroups\Pages;

use App\Actions\MasterData\SaveArticleGroup;
use App\Filament\Concerns\BoundToHouse;
use App\Filament\Resources\ArticleGroups\ArticleGroupResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditArticleGroup extends EditRecord
{
    use BoundToHouse;

    protected static string $resource = ArticleGroupResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.article_group_edit');
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(SaveArticleGroup::class)->handle(auth()->user(), $this->boundHouseId, $data, $record->getKey());
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $k) => ['data.'.$k => $m])->all()
            );
        }
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()->success()->title(__('pms.article_group.notifications.saved'));
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label(__('pms.article_group.actions.save'));
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label(__('pms.common.back_to_list'));
    }
}
