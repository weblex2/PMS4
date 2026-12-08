<?php

namespace App\Filament\Resources\NumberSequences\Pages;

use App\Filament\Resources\NumberSequences\NumberSequenceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListNumberSequences extends ListRecords
{
    protected static string $resource = NumberSequenceResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.number_sequences');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('pms.number_sequence.actions.create'))];
    }
}
