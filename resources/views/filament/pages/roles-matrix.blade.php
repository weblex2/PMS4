<x-filament-panels::page>
    <x-filament::callout
        icon="heroicon-o-information-circle"
        :description="__('pms.rights_matrix.note')"
    />

    {{ $this->table }}
</x-filament-panels::page>
