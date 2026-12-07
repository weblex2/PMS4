<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\AccessRoleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListRoles extends ListRecords
{
    protected static string $resource = AccessRoleResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.roles');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('pms.role.actions.create')),
        ];
    }
}
