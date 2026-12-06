@php
    $switcherUser = auth()->user();
    $switcherHouses = $switcherUser ? app(\App\Actions\Houses\AccessibleHouses::class)->forUser($switcherUser) : collect();
    $switcherCurrent = app(\App\Support\CurrentHouse::class)->house;
    $switcherIsAdmin = $switcherUser?->hasRole(\App\Enums\Role::Admin->value) ?? false;
    $switcherBox = 'flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm text-gray-950 min-h-11 lg:min-h-0';
@endphp

@if ($switcherHouses->count() >= 2)
    <x-filament::dropdown placement="bottom-end">
        <x-slot name="trigger">
            <button
                type="button"
                aria-haspopup="menu"
                aria-label="{{ __('pms.switcher.aria_label', ['name' => $switcherCurrent?->name]) }}"
                class="{{ $switcherBox }}"
            >
                <x-filament::icon icon="heroicon-o-building-office-2" class="h-5 w-5 shrink-0 text-gray-500" />
                <span class="truncate max-w-[8rem] sm:max-w-[16rem]">{{ $switcherCurrent?->name }}</span>
                <x-filament::icon icon="heroicon-m-chevron-down" class="h-5 w-5 shrink-0 text-gray-500" />
            </button>
        </x-slot>

        <x-filament::dropdown.header>
            {{ __('pms.switcher.menu_heading') }}
        </x-filament::dropdown.header>

        <x-filament::dropdown.list>
            @foreach ($switcherHouses as $switcherHouse)
                @php $isCurrent = $switcherCurrent?->id === $switcherHouse->id; @endphp
                <form method="POST" action="{{ route('pms.house.switch') }}">
                    @csrf
                    <input type="hidden" name="house_id" value="{{ $switcherHouse->id }}">
                    <x-filament::dropdown.list.item
                        tag="button"
                        type="submit"
                        :aria-current="$isCurrent ? 'true' : null"
                        :class="$isCurrent ? 'font-semibold' : ''"
                    >
                        <span class="flex items-center gap-2">
                            @if ($isCurrent)
                                <x-filament::icon icon="heroicon-m-check" class="h-5 w-5 text-primary-600" />
                            @endif
                            <span>{{ $switcherHouse->name }}</span>
                        </span>
                    </x-filament::dropdown.list.item>
                </form>
            @endforeach
        </x-filament::dropdown.list>
    </x-filament::dropdown>
@elseif ($switcherHouses->count() === 1)
    <div class="{{ $switcherBox }}">
        <x-filament::icon icon="heroicon-o-building-office-2" class="h-5 w-5 shrink-0 text-gray-500" />
        <span class="truncate max-w-[8rem] sm:max-w-[16rem]">{{ $switcherHouses->first()->name }}</span>
    </div>
@else
    <div class="flex items-center gap-2 rounded-lg bg-warning-50 px-4 py-2 text-sm text-warning-600">
        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-5 w-5 shrink-0" />
        <span>{{ $switcherIsAdmin ? __('pms.switcher.none_exist') : __('pms.switcher.none_assigned') }}</span>
    </div>
@endif
