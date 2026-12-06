<?php

use App\Http\Middleware\SetCurrentHouse;
use App\Http\Middleware\SetLocale;
use App\Models\House;
use App\Models\User;
use App\Services\HouseDatabase;
use App\Support\CurrentHouse;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function readyHouse(string $name): House
{
    $house = House::factory()->create(['name' => $name, 'is_active' => true]);
    $db = app(HouseDatabase::class);
    $db->create($house);
    $db->migrate($house);

    return $house;
}

function connectedDb(): string
{
    return DB::connection('house')->selectOne('SELECT DATABASE() AS d')->d;
}

it('defaults to the first house by name and connects it', function () {
    $d = readyHouse('Delta');
    $a = readyHouse('Alpha');
    $user = User::factory()->create();
    $user->houses()->attach([$a->id, $d->id]);

    $this->actingAs($user)->get('/admin')->assertOk();

    expect(session('house_id'))->toBe($a->id)
        ->and(connectedDb())->toBe('pms_test_house_'.$a->id);
});

it('uses the session house when allowed', function () {
    $d = readyHouse('Delta');
    $a = readyHouse('Alpha');
    $user = User::factory()->create();
    $user->houses()->attach([$a->id, $d->id]);

    $this->actingAs($user)->withSession(['house_id' => $d->id])->get('/admin')->assertOk();

    expect(session('house_id'))->toBe($d->id)
        ->and(connectedDb())->toBe('pms_test_house_'.$d->id);
});

it('ignores a foreign house id in the session', function () {
    $a = readyHouse('Alpha');
    $c = readyHouse('Charlie');
    $user = User::factory()->create();
    $user->houses()->attach([$a->id]);

    $this->actingAs($user)->withSession(['house_id' => $c->id])->get('/admin')->assertOk();

    expect(session('house_id'))->toBe($a->id)
        ->and(connectedDb())->toBe('pms_test_house_'.$a->id);
});

it('lets admins use any active house without assignment', function () {
    $c = readyHouse('Charlie');
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->withSession(['house_id' => $c->id])->get('/admin')->assertOk();

    expect(session('house_id'))->toBe($c->id)
        ->and(connectedDb())->toBe('pms_test_house_'.$c->id);
});

it('lets users without a house through', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->withSession(['house_id' => 12345])->get('/admin')->assertOk();

    expect(session('house_id'))->toBeNull()
        ->and(app(CurrentHouse::class)->house)->toBeNull();
});

it('marks the house unavailable when its database is missing', function () {
    $house = House::factory()->create(['is_active' => true]);
    $user = User::factory()->create();
    $user->houses()->attach($house->id);

    $this->actingAs($user)->get('/admin')->assertOk();

    expect(app(CurrentHouse::class)->available)->toBeFalse()
        ->and(app(CurrentHouse::class)->house?->id)->toBe($house->id);
});

it('registers SetCurrentHouse as persistent livewire middleware after SetLocale', function () {
    expect(Livewire::getPersistentMiddleware())
        ->toContain(SetLocale::class)
        ->toContain(SetCurrentHouse::class);

    $mw = Filament::getPanel('admin')->getAuthMiddleware();
    expect(array_search(SetLocale::class, $mw, true))
        ->toBeLessThan(array_search(SetCurrentHouse::class, $mw, true));
});
