<?php

namespace App\Filament\Resources\Languages\Pages;

use App\Filament\Resources\Languages\LanguageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListLanguages extends ListRecords
{
    protected static string $resource = LanguageResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.languages');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('pms.languages.actions.create'))];
    }
}
