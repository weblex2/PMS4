<?php

namespace App\Filament\Resources\Amenities\Pages;

use App\Filament\Concerns\BoundToHouse;
use App\Filament\Resources\Amenities\AmenityResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListAmenities extends ListRecords
{
    use BoundToHouse;

    protected static string $resource = AmenityResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.amenities');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('pms.amenity.actions.create'))];
    }
}
