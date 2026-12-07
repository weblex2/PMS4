<?php

use App\Filament\Resources\Houses\Pages\ListHouses;
use App\Models\House;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->admin()->create());
});

it('shows the house columns', function () {
    Livewire::test(ListHouses::class)
        ->assertTableColumnExists('name')
        ->assertTableColumnExists('city')
        ->assertTableColumnExists('check_in_time')
        ->assertTableColumnExists('check_out_time')
        ->assertTableColumnExists('is_active');
});

it('lists houses sorted by name', function () {
    $beta = House::factory()->create(['name' => 'Beta']);
    $alpha = House::factory()->create(['name' => 'Alpha']);

    Livewire::test(ListHouses::class)->assertCanSeeTableRecords([$alpha, $beta], inOrder: true);
});

it('deactivates a house after confirmation', function () {
    $house = House::factory()->create(['is_active' => true]);

    Livewire::test(ListHouses::class)->callTableAction('deactivate', $house);

    expect($house->fresh()->is_active)->toBeFalse();
});

it('activates an inactive house', function () {
    $house = House::factory()->create(['is_active' => false]);

    Livewire::test(ListHouses::class)->callTableAction('activate', $house);

    expect($house->fresh()->is_active)->toBeTrue();
});

it('shows only the matching toggle action', function () {
    $active = House::factory()->create(['is_active' => true]);
    $inactive = House::factory()->create(['is_active' => false]);

    Livewire::test(ListHouses::class)
        ->assertTableActionHidden('activate', $active)
        ->assertTableActionHidden('deactivate', $inactive);
});

it('filters by status', function () {
    $active = House::factory()->create(['is_active' => true]);
    $inactive = House::factory()->create(['is_active' => false]);

    Livewire::test(ListHouses::class)
        ->filterTable('is_active', false)
        ->assertCanSeeTableRecords([$inactive])
        ->assertCanNotSeeTableRecords([$active]);
});

it('has no delete action', function () {
    Livewire::test(ListHouses::class)->assertTableActionDoesNotExist('delete');
});
