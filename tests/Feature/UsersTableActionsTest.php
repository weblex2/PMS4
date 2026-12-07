<?php

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
});

it('has no role filter and keeps the admin filter', function () {
    $user = User::factory()->create();

    Livewire::test(ListUsers::class)
        ->assertTableFilterExists('is_admin')
        ->filterTable('is_admin', true)
        ->assertCanSeeTableRecords([$this->admin])
        ->assertCanNotSeeTableRecords([$user]);

    expect(Livewire::test(ListUsers::class)->instance()->getTable()->getFilter('role'))->toBeNull();
});

it('filters by status', function () {
    $inactive = User::factory()->inactive()->create();

    Livewire::test(ListUsers::class)
        ->filterTable('is_active', false)
        ->assertCanSeeTableRecords([$inactive])
        ->assertCanNotSeeTableRecords([$this->admin]);
});

it('deactivates another user after confirmation', function () {
    $user = User::factory()->create();

    Livewire::test(ListUsers::class)->callTableAction('deactivate', $user);

    expect($user->fresh()->is_active)->toBeFalse();
});

it('activates an inactive user', function () {
    $user = User::factory()->inactive()->create();

    Livewire::test(ListUsers::class)->callTableAction('activate', $user);

    expect($user->fresh()->is_active)->toBeTrue();
});

it('hides the deactivate action on the own row', function () {
    Livewire::test(ListUsers::class)->assertTableActionHidden('deactivate', $this->admin);
});

it('has no delete action', function () {
    Livewire::test(ListUsers::class)->assertTableActionDoesNotExist('delete');
});
