<?php

namespace App\Filament\Resources\Rooms\Pages;

use App\Filament\Concerns\BoundToHouse;
use App\Filament\Resources\Rooms\RoomResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListRooms extends ListRecords
{
    use BoundToHouse;

    protected static string $resource = RoomResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.rooms');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('pms.room.actions.create'))];
    }
}
