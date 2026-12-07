<?php

namespace App\Filament\Resources\Houses\Pages;

use App\Filament\Resources\Houses\HouseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListHouses extends ListRecords
{
    protected static string $resource = HouseResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.houses');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('pms.house.actions.create')),
        ];
    }
}
