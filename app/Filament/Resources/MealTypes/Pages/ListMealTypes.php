<?php

namespace App\Filament\Resources\MealTypes\Pages;

use App\Filament\Concerns\BoundToHouse;
use App\Filament\Resources\MealTypes\MealTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListMealTypes extends ListRecords
{
    use BoundToHouse;

    protected static string $resource = MealTypeResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.meal_types');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('pms.meal_type.actions.create'))];
    }
}
