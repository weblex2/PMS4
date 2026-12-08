<?php

namespace App\Filament\Resources\RoomTypes\Pages;

use App\Filament\Concerns\BoundToHouse;
use App\Filament\Resources\RoomTypes\RoomTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListRoomTypes extends ListRecords
{
    use BoundToHouse;

    protected static string $resource = RoomTypeResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.room_types');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('pms.room_type.actions.create'))];
    }
}
