<?php

use App\Models\House;
use App\Models\User;
use App\Services\HouseDatabase;

function dashHouse(array $attrs = []): House
{
    $house = House::factory()->create(array_merge(['name' => 'Alpha', 'is_active' => true], $attrs));
    $db = app(HouseDatabase::class);
    $db->create($house);
    $db->migrate($house);

    return $house;
}

it('shows the current house card with address and times', function () {
    $house = dashHouse(['street' => 'Hauptstr. 1', 'zip' => '80331', 'city' => 'München']);
    $user = User::factory()->create(['first_name' => 'Max', 'name' => 'Muster']);
    $user->houses()->attach($house->id);

    $this->actingAs($user)->get('/admin')
        ->assertOk()
        ->assertSee('Dashboard')
        ->assertSee('Hallo, Max.')
        ->assertSee('Aktuelles Haus')
        ->assertSee('Alpha')
        ->assertSee('Hauptstr. 1, 80331 München')
        ->assertSee('15:00 Uhr')
        ->assertSee('11:00 Uhr')
        ->assertSee('Die Bereiche für Reservierungen, Housekeeping und Abrechnung folgen');
});

it('omits empty address parts', function () {
    $house = dashHouse(['street' => null, 'zip' => null, 'city' => 'München']);
    $user = User::factory()->create();
    $user->houses()->attach($house->id);

    $this->actingAs($user)->get('/admin')
        ->assertOk()
        ->assertSee('München')
        ->assertDontSee(', München')
        ->assertDontSee('München,');
});

it('shows the no-house state for non-admins', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/admin')
        ->assertOk()
        ->assertSee('Kein Haus zugeordnet')
        ->assertSee('Bitten Sie einen Administrator')
        ->assertDontSee('Aktuelles Haus');
});

it('shows the admin no-house state', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/admin')
        ->assertOk()
        ->assertSee('Noch kein Haus vorhanden')
        ->assertSee('Legen Sie unter');
});

it('shows the unavailable state when the house database is missing', function () {
    $house = House::factory()->create(['name' => 'Alpha', 'is_active' => true]);
    $user = User::factory()->create();
    $user->houses()->attach($house->id);

    $this->actingAs($user)->get('/admin')
        ->assertOk()
        ->assertSee('Haus nicht verfügbar')
        ->assertDontSee('Aktuelles Haus');
});

it('translates the dashboard for english users', function () {
    $house = dashHouse();
    $user = User::factory()->create(['locale' => 'en']);
    $user->houses()->attach($house->id);

    $this->actingAs($user)->get('/admin')
        ->assertOk()
        ->assertSee('Current house')
        ->assertSee('15:00')
        ->assertDontSee('15:00 Uhr');
});

it('sets the page title and shows navigation for all roles', function () {
    foreach (['Rezeption', 'Housekeeping', 'Buchhaltung'] as $role) {
        $user = User::factory()->withRoleIn(House::factory()->create(), startRole($role))->create();

        $this->actingAs($user)->get('/admin')
            ->assertOk()
            ->assertSee('<title>Dashboard – PMS</title>', false)
            ->assertSee('fi-sidebar-item', false)
            ->assertSee('Dashboard');
    }
});
