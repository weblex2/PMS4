<?php

namespace App\Filament\Resources\TaxRates\Pages;

use App\Filament\Concerns\BoundToHouse;
use App\Filament\Resources\TaxRates\TaxRateResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListTaxRates extends ListRecords
{
    use BoundToHouse;

    protected static string $resource = TaxRateResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('pms.meta.page.tax_rates');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('pms.tax_rate.actions.create'))];
    }
}
