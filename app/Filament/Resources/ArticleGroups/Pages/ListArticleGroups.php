<?php

namespace App\Filament\Resources\ArticleGroups\Pages;

use App\Filament\Concerns\BoundToHouse;
use App\Filament\Resources\ArticleGroups\ArticleGroupResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListArticleGroups extends ListRecords
{
    use BoundToHouse;

    protected static string $resource = ArticleGroupResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.article_groups');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('pms.article_group.actions.create'))];
    }
}
