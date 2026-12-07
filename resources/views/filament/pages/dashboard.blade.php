<x-filament-panels::page>
    <p class="text-sm text-gray-600">{{ __('pms.dashboard.greeting', ['name' => $firstName]) }}</p>

    @if (! $house)
        <div class="flex gap-3 rounded-xl border border-amber-200 bg-amber-50 p-6 text-amber-800">
            <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-6 w-6 shrink-0" />
            <div>
                <h2 class="text-base font-semibold">{{ $isAdmin ? __('pms.dashboard.no_house.admin_heading') : __('pms.dashboard.no_house.heading') }}</h2>
                <p class="mt-1 text-sm">{{ $isAdmin ? __('pms.dashboard.no_house.admin_body') : __('pms.dashboard.no_house.body') }}</p>
            </div>
        </div>
    @elseif (! $available)
        <div class="flex gap-3 rounded-xl border border-danger-200 bg-danger-50 p-6 text-danger-700">
            <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-6 w-6 shrink-0" />
            <div>
                <h2 class="text-base font-semibold">{{ __('pms.dashboard.unavailable.heading') }}</h2>
                <p class="mt-1 text-sm">{{ __('pms.dashboard.unavailable.body') }}</p>
            </div>
        </div>
    @else
        @if ($noRights)
            <div class="flex gap-3 rounded-xl border border-info-200 bg-info-50 p-6 text-info-700">
                <x-filament::icon icon="heroicon-o-information-circle" class="h-6 w-6 shrink-0" />
                <div>
                    <h2 class="text-base font-semibold">{{ __('pms.dashboard.no_rights.heading') }}</h2>
                    <p class="mt-1 text-sm">{{ __('pms.dashboard.no_rights.body') }}</p>
                </div>
            </div>
        @endif

        <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
            <h2 class="text-2xl font-semibold text-gray-950">{{ __('pms.dashboard.current_house.title') }}</h2>
            <dl class="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-[max-content_1fr]">
                <dt class="font-semibold text-gray-600">{{ __('pms.dashboard.current_house.house') }}</dt>
                <dd class="text-gray-950">{{ $house->name }}</dd>
                @if ($address !== '')
                    <dt class="font-semibold text-gray-600">{{ __('pms.dashboard.current_house.address') }}</dt>
                    <dd class="text-gray-950">{{ $address }}</dd>
                @endif
                <dt class="font-semibold text-gray-600">{{ __('pms.dashboard.current_house.check_in') }}</dt>
                <dd class="text-gray-950">{{ __('pms.common.time', ['time' => substr($house->check_in_time, 0, 5)]) }}</dd>
                <dt class="font-semibold text-gray-600">{{ __('pms.dashboard.current_house.check_out') }}</dt>
                <dd class="text-gray-950">{{ __('pms.common.time', ['time' => substr($house->check_out_time, 0, 5)]) }}</dd>
            </dl>
            <p class="mt-6 text-sm text-gray-600">{{ __('pms.dashboard.placeholder') }}</p>
        </div>
    @endif
</x-filament-panels::page>
