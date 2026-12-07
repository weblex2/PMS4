<?php

use App\Filament\Pages\Dashboard;
use App\Models\House;
use App\Models\User;
use App\Services\HouseDatabase;
use Illuminate\Support\Facades\DB;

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

it('hints at missing rights for a non-admin without role and permission', function (string $locale) {
    $house = dashHouse();
    $user = User::factory()->create(['locale' => $locale]);
    $user->houses()->attach($house->id);

    $this->actingAs($user)->get('/admin')
        ->assertOk()
        ->assertSeeInOrder([
            trans('pms.dashboard.no_rights.heading', [], $locale),
            trans('pms.dashboard.no_rights.body', [], $locale),
            trans('pms.dashboard.current_house.title', [], $locale),
        ]);
})->with(['de', 'en']);

it('shows no rights hint with a role, even one without permissions', function () {
    $house = dashHouse();
    $user = User::factory()->withRoleIn($house, startRole('Housekeeping'))->create();
    DB::table('access_role_permissions')->where('role_id', startRole('Housekeeping')->id)->delete();

    $this->actingAs($user)->get('/admin')
        ->assertOk()
        ->assertSee('Aktuelles Haus')
        ->assertDontSee('Keine Rechte in diesem Haus');
});

it('shows no rights hint with only an allow exception', function () {
    $house = dashHouse();
    $user = User::factory()->create();
    $user->houses()->attach($house->id);
    DB::table('user_house_permissions')->insert([
        'user_id' => $user->id, 'house_id' => $house->id, 'permission' => 'audit.view', 'effect' => 'allow',
    ]);

    $this->actingAs($user)->get('/admin')
        ->assertOk()
        ->assertSee('Aktuelles Haus')
        ->assertDontSee('Keine Rechte in diesem Haus');
});

it('shows no rights hint to admins or without a house', function () {
    $this->actingAs(User::factory()->create())->get('/admin')->assertDontSee('Keine Rechte in diesem Haus');

    dashHouse();
    $this->actingAs(User::factory()->admin()->create())->get('/admin')
        ->assertSee('Aktuelles Haus')
        ->assertDontSee('Keine Rechte in diesem Haus');
});

it('grants dashboard access to active users only', function () {
    $this->actingAs(User::factory()->create());
    expect(Dashboard::canAccess())->toBeTrue();

    $this->actingAs(User::factory()->inactive()->create());
    expect(Dashboard::canAccess())->toBeFalse();
});
