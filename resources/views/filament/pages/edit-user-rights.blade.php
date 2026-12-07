<x-filament-panels::page>
    @foreach ($callouts as $callout)
        <x-filament::callout
            icon="heroicon-o-information-circle"
            :description="__('pms.user_rights.callouts.' . $callout)"
        />
    @endforeach

    @unless ($isAdminTarget)
        <form wire:submit="saveRoles" class="grid gap-3">
            {{ $this->rolesForm }}

            <div class="flex items-center gap-3">
                <x-filament::button type="submit" :disabled="! $canSaveRoles">
                    {{ __('pms.user_rights.actions.save_roles') }}
                </x-filament::button>
                @if ($rolesDirty)
                    <p class="text-sm text-gray-600">{{ __('pms.user_rights.unsaved') }}</p>
                @endif
            </div>
        </form>

        <form wire:submit="saveRights" class="grid gap-3">
            <div>
                <h2 class="text-2xl font-semibold text-gray-950">{{ __('pms.user_rights.sections.rights') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('pms.user_rights.helpers.rights') }}</p>
            </div>

            {{ $this->rightsForm }}

            <div class="flex items-center gap-3">
                <x-filament::button type="submit" :disabled="! $canSaveRights">
                    {{ __('pms.user_rights.actions.save_rights') }}
                </x-filament::button>
                @if ($rightsDirty)
                    <p class="text-sm text-gray-600">{{ __('pms.user_rights.unsaved') }}</p>
                @endif
            </div>
        </form>
    @endunless
</x-filament-panels::page>
