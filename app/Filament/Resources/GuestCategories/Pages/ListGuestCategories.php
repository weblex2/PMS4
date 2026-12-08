<?php

namespace App\Filament\Resources\GuestCategories\Pages;

use App\Filament\Concerns\BoundToHouse;
use App\Filament\Resources\GuestCategories\GuestCategoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListGuestCategories extends ListRecords
{
    use BoundToHouse;

    protected static string $resource = GuestCategoryResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.guest_categories');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('pms.guest_category.actions.create'))];
    }
}
