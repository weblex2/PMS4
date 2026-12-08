<?php

namespace App\Filament\Resources\UnitBlocks\Pages;

use App\Filament\Concerns\BoundToHouse;
use App\Filament\Resources\UnitBlocks\UnitBlockResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListUnitBlocks extends ListRecords
{
    use BoundToHouse;

    protected static string $resource = UnitBlockResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.unit_blocks');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('pms.unit_block.actions.create'))];
    }
}
