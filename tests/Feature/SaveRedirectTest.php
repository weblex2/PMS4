<?php

use App\Filament\Pages\EditUserRights;
use App\Filament\Pages\UserRights;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\UserResource;
use App\Models\AccessRole;
use App\Models\House;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->house = House::factory()->create();
    $this->role = AccessRole::factory()->create();
    $this->target = User::factory()->withRoleIn($this->house, $this->role)->create();
    $this->actingAs(User::factory()->admin()->create());
});

it('returns to the list after saving a resource', function () {
    Livewire::test(EditUser::class, ['record' => $this->target->getRouteKey()])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertRedirect(UserResource::getUrl('index'));
});

it('returns to the user rights list after saving roles or rights', function (string $method) {
    Livewire::withQueryParams(['house' => $this->house->id])
        ->test(EditUserRights::class, ['user' => (string) $this->target->id])
        ->call($method)
        ->assertRedirect(UserRights::getUrl(['house' => $this->house->id]));
})->with(['saveRoles', 'saveRights']);

it('stays on the page while the other section has unsaved changes', function () {
    Livewire::withQueryParams(['house' => $this->house->id])
        ->test(EditUserRights::class, ['user' => (string) $this->target->id])
        ->set('rightsData.audit__view', 'allow')
        ->call('saveRoles')
        ->assertNoRedirect();
});
