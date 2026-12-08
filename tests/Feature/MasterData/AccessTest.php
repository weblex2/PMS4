<?php

use App\Exceptions\HouseUnavailable;
use App\Filament\Resources\Amenities\AmenityResource;
use App\Filament\Resources\Amenities\Pages\CreateAmenity;
use App\Filament\Resources\Amenities\Pages\EditAmenity;
use App\Filament\Resources\Amenities\Pages\ListAmenities;
use App\Models\House\Amenity;
use App\Models\User;
use App\Support\CurrentHouse;
use App\Support\MasterData\HouseGate;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->house = readyHouse('A');
    enterTestHouse($this->house);
    $this->gate = app(HouseGate::class);
});

it('lets a user pass with one of the named rights', function () {
    $user = User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create();

    $this->gate->authorize($user, $this->house->id, 'masterdata.manage', 'masterdata.view');
})->throwsNoExceptions();

it('rejects a user without the right', function () {
    $user = User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create();

    $this->gate->authorize($user, $this->house->id, 'masterdata.manage');
})->throws(AuthorizationException::class);

it('rejects a house that is not the current one, even for admins', function () {
    $other = readyHouse('B');
    enterTestHouse($other);

    $this->gate->authorize(User::factory()->admin()->create(), $this->house->id, 'masterdata.manage');
})->throws(AuthorizationException::class);

it('reports an unavailable house database', function () {
    app()->instance(CurrentHouse::class, new CurrentHouse($this->house, false));

    $this->gate->authorize(User::factory()->admin()->create(), $this->house->id, 'masterdata.manage');
})->throws(HouseUnavailable::class);

it('opens the resource only with a house, a reachable database and the view right', function () {
    $this->actingAs(User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create());
    $amenity = new Amenity;

    expect(AmenityResource::canAccess())->toBeTrue()
        ->and(AmenityResource::canCreate())->toBeFalse()
        ->and(AmenityResource::canEdit($amenity))->toBeFalse();

    app()->instance(CurrentHouse::class, new CurrentHouse($this->house, false));
    expect(AmenityResource::canAccess())->toBeFalse();

    app()->instance(CurrentHouse::class, new CurrentHouse(null));
    expect(AmenityResource::canAccess())->toBeFalse();

    enterTestHouse($this->house);
    $this->actingAs(User::factory()->create());
    expect(AmenityResource::canAccess())->toBeFalse();
});

it('allows changes with the manage right but never deleting', function () {
    $this->actingAs(User::factory()->admin()->create());
    $amenity = new Amenity;

    expect(AmenityResource::canCreate())->toBeTrue()
        ->and(AmenityResource::canEdit($amenity))->toBeTrue()
        ->and(AmenityResource::canDelete($amenity))->toBeFalse()
        ->and(AmenityResource::canDeleteAny())->toBeFalse();
});

it('returns to the overview after creating and editing', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateAmenity::class)->fillForm(['name_de' => 'Balkon', 'name_en' => 'Balcony'])
        ->call('create')->assertHasNoFormErrors()->assertRedirect(AmenityResource::getUrl('index'));

    $id = Amenity::query()->value('id');
    Livewire::test(EditAmenity::class, ['record' => $id])->fillForm(['name_en' => 'Terrace'])
        ->call('save')->assertHasNoFormErrors()->assertRedirect(AmenityResource::getUrl('index'));
    Livewire::test(CreateAmenity::class)->fillForm(['name_de' => 'Balkon', 'name_en' => 'x'])
        ->call('create')->assertHasFormErrors(['name_de']);
    Livewire::test(ListAmenities::class)->callAction(Filament\Actions\Testing\TestAction::make('toggleActive')->table(Amenity::query()->find($id)));

    expect(Amenity::query()->find($id)->only('name_en', 'is_active'))->toBe(['name_en' => 'Terrace', 'is_active' => false]);
});
