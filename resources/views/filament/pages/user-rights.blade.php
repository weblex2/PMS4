<x-filament-panels::page>
    <div class="max-w-md">
        <label for="house" class="text-sm font-semibold text-gray-950">{{ __('pms.user_rights.fields.house') }}</label>
        <x-filament::input.wrapper class="mt-1">
            <x-filament::input.select id="house" wire:model.live="houseId" aria-describedby="house-helper">
                @foreach ($this->houseOptions() as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
        <p id="house-helper" class="mt-1 text-sm text-gray-600">{{ __('pms.user_rights.helpers.house') }}</p>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
