<?php

use App\Models\House;
use App\Models\User;
use App\Services\HouseDatabase;

function switcherHouse(string $name, bool $active = true): House
{
    $house = House::factory()->create(['name' => $name, 'is_active' => $active]);
    $db = app(HouseDatabase::class);
    $db->create($house);
    $db->migrate($house);

    return $house;
}

it('shows a dropdown with all assigned houses for two or more houses', function () {
    $a = switcherHouse('Alpha');
    $d = switcherHouse('Delta');
    $user = User::factory()->create();
    $user->houses()->attach([$a->id, $d->id]);

    $this->actingAs($user)->get('/admin')
        ->assertOk()
        ->assertSee('Haus wählen')
        ->assertSee('Alpha')
        ->assertSee('Delta')
        ->assertSee('aria-label="Haus wechseln. Aktuelles Haus: Alpha"', false)
        ->assertSee('action="'.route('pms.house.switch').'"', false)
        ->assertSee('name="house_id" value="'.$d->id.'"', false)
        ->assertSee('aria-current="true"', false);
});

it('shows a static name for exactly one house', function () {
    $a = switcherHouse('Alpha');
    $user = User::factory()->create();
    $user->houses()->attach([$a->id]);

    $this->actingAs($user)->get('/admin')
        ->assertOk()
        ->assertSee('Alpha')
        ->assertDontSee('Haus wählen')
        ->assertDontSee('name="house_id"', false);
});

it('shows a hint for non-admins without a house', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/admin')->assertOk()->assertSee('Kein Haus zugeordnet');
});

it('shows a hint for admins when no active house exists', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('Kein Haus vorhanden');
});

it('lists all active houses for admins without assignment', function () {
    switcherHouse('Alpha');
    switcherHouse('Delta');
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/admin')
        ->assertOk()
        ->assertSee('Haus wählen')
        ->assertSee('Alpha')
        ->assertSee('Delta');
});

it('never lists foreign or inactive houses', function () {
    $a = switcherHouse('Alpha');
    $b = switcherHouse('Bravo');
    $c = switcherHouse('Charlie');
    $x = switcherHouse('Xray-Fremd');
    $off = switcherHouse('Zulu-Inaktiv', false);
    $user = User::factory()->create();
    $user->houses()->attach([$a->id, $b->id, $c->id, $off->id]);
    $other = User::factory()->create();
    $other->houses()->attach([$x->id]);

    $this->actingAs($user)->get('/admin')
        ->assertOk()
        ->assertSee('Bravo')
        ->assertDontSee('Xray-Fremd')
        ->assertDontSee('Zulu-Inaktiv');
});

it('translates the menu heading for english users', function () {
    $a = switcherHouse('Alpha');
    $d = switcherHouse('Delta');
    $user = User::factory()->create(['locale' => 'en']);
    $user->houses()->attach([$a->id, $d->id]);

    $this->actingAs($user)->get('/admin')
        ->assertOk()
        ->assertSee('Select house')
        ->assertDontSee('Haus wählen');
});
