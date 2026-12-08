<x-filament-panels::page>
    @if ($plainTextToken !== null)
        <x-filament::section>
            <x-slot name="heading">{{ __('pms.api_token.plain.heading') }}</x-slot>
            <x-slot name="description">{{ __('pms.api_token.plain.body') }}</x-slot>

            <code class="block select-all break-all rounded-lg bg-gray-100 p-3 font-mono text-sm text-gray-950">{{ $plainTextToken }}</code>
        </x-filament::section>
    @endif

    {{ $this->table }}
</x-filament-panels::page>
