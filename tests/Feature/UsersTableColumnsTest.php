<?php

use App\Enums\Role;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\House;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->admin = User::factory()->admin()->create(['name' => 'Anna Admin']);
    $this->actingAs($this->admin);
});

it('shows the user columns', function () {
    Livewire::test(ListUsers::class)
        ->assertTableColumnExists('name')
        ->assertTableColumnExists('email')
        ->assertTableColumnExists('is_admin')
        ->assertTableColumnExists('role_labels')
        ->assertTableColumnExists('house_names')
        ->assertTableColumnExists('two_factor')
        ->assertTableColumnExists('is_active');
});

it('shows translated role labels', function () {
    $user = User::factory()->withRole(Role::Reception)->create();

    Livewire::test(ListUsers::class)
        ->assertTableColumnStateSet('role_labels', ['Rezeption'], $user);
});

it('limits the house badges to three plus a counter', function () {
    $user = User::factory()->create();
    $user->houses()->attach(House::factory()->count(5)->sequence(
        ['name' => 'A'], ['name' => 'B'], ['name' => 'C'], ['name' => 'D'], ['name' => 'E'],
    )->create()->pluck('id'));

    Livewire::test(ListUsers::class)
        ->assertTableColumnStateSet('house_names', ['A', 'B', 'C', '+2'], $user);
});

it('sorts users by name', function () {
    $zoe = User::factory()->create(['name' => 'Zoe']);
    $bob = User::factory()->create(['name' => 'Bob']);

    Livewire::test(ListUsers::class)->assertCanSeeTableRecords([$this->admin, $bob, $zoe], inOrder: true);
});
