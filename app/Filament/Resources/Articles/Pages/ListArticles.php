<?php

namespace App\Filament\Resources\Articles\Pages;

use App\Filament\Concerns\BoundToHouse;
use App\Filament\Resources\Articles\ArticleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListArticles extends ListRecords
{
    use BoundToHouse;

    protected static string $resource = ArticleResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.articles');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('pms.article.actions.create'))];
    }
}
