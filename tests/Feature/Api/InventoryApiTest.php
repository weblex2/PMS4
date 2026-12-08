<?php

use App\Models\AccessRole;
use App\Models\House\Amenity;
use App\Models\House\Room;
use App\Models\House\RoomType;
use App\Models\House\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->house = readyHouse('A');
    enterTestHouse($this->house);
    $this->manager = User::factory()->withRoleIn($this->house, startRole('Buchhaltung'))->create();
    $this->viewer = User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create();
    $this->nobody = User::factory()->withRoleIn($this->house, AccessRole::factory()->create())->create();
    $type = fn (string $code, bool $dorm) => RoomType::create(
        ['code' => $code, 'name_de' => $code.' de', 'name_en' => $code.' en', 'max_occupancy' => 8, 'is_dorm' => $dorm]
    );
    $this->dorm = $type('DORM', true);
    $this->double = $type('DZ', false);
    $this->room = Room::create(['number' => '101', 'room_type_id' => $this->dorm->id, 'gender' => 'female', 'is_active' => false]);
    $this->bed = Unit::create(['room_id' => $this->room->id, 'kind' => 'bed', 'label' => 'A', 'is_active' => false]);
});

function inventoryApi(User $user, string $method, string $path, array $data = [], ?int $houseId = null)
{
    app('auth')->forgetGuards();

    return test()->flushHeaders()->withToken($user->createToken('t')->plainTextToken)
        ->json($method, apiUrl($path), $data, ['X-House-Id' => (string) ($houseId ?? test()->house->id)]);
}

it('lists with the view right and refuses without any right', function (string $path) {
    inventoryApi($this->viewer, 'GET', $path)->assertOk()->assertJsonStructure(['data', 'meta' => ['total']]);
    inventoryApi($this->nobody, 'GET', $path)->assertForbidden();
})->with(['room-types', 'rooms', 'units']);

it('lists rooms with their units and both type names', function () {
    inventoryApi($this->viewer, 'GET', 'rooms')->assertJsonPath('data.0.units.0.label', 'A');
    inventoryApi($this->viewer, 'GET', 'room-types')
        ->assertJsonPath('data.0.name_de', 'DORM de')->assertJsonPath('data.0.name_en', 'DORM en');
});

it('lists units with units.block only', function () {
    $role = AccessRole::factory()->create();
    DB::table('access_role_permissions')->insert(['role_id' => $role->id, 'permission' => 'units.block']);
    $blocker = User::factory()->withRoleIn($this->house, $role)->create();

    inventoryApi($blocker, 'GET', 'units')->assertOk();
    inventoryApi($blocker, 'GET', 'rooms')->assertForbidden();
});

it('writes with the manage right only', function (string $method, Closure $path, Closure $data, int $status) {
    inventoryApi($this->viewer, $method, $path->call($this), $data->call($this))->assertForbidden();
    inventoryApi($this->manager, $method, $path->call($this), $data->call($this))->assertStatus($status);
})->with([
    'create type' => ['POST', fn () => 'room-types', fn () => ['code' => 'EZ', 'name_de' => 'E', 'name_en' => 'S', 'max_occupancy' => 1], 201],
    'patch type' => ['PATCH', fn () => 'room-types/'.$this->double->id, fn () => ['name_en' => 'x'], 200],
    'create room' => ['POST', fn () => 'rooms', fn () => ['number' => '102', 'room_type_id' => $this->double->id], 201],
    'patch room' => ['PATCH', fn () => 'rooms/'.$this->room->id, fn () => ['floor' => 1], 200],
    'add bed' => ['POST', fn () => "rooms/{$this->room->id}/beds", fn () => ['label' => 'B'], 201],
    'patch unit' => ['PATCH', fn () => 'units/'.$this->bed->id, fn () => ['label' => 'C'], 200],
]);

it('keeps everything that a PATCH did not send', function () {
    $amenity = Amenity::create(['name_de' => 'Balkon', 'name_en' => 'Balcony']);
    $this->dorm->amenities()->attach($amenity);

    inventoryApi($this->manager, 'PATCH', 'room-types/'.$this->dorm->id, ['name_en' => 'x'])
        ->assertOk()->assertJsonPath('data.amenity_ids', [$amenity->id]);
    inventoryApi($this->manager, 'PATCH', 'rooms/'.$this->room->id, ['floor' => 3])->assertOk();
    inventoryApi($this->manager, 'PATCH', 'units/'.$this->bed->id, ['label' => 'Z'])
        ->assertOk()->assertJsonPath('data.is_active', false);

    expect($this->room->fresh()->only(['number', 'floor', 'room_type_id', 'gender', 'is_active']))->toBe(
        ['number' => '101', 'floor' => 3, 'room_type_id' => $this->dorm->id, 'gender' => 'female', 'is_active' => false]
    );
});

it('refuses activating a bed outside a dorm', function () {
    $this->room->update(['room_type_id' => $this->double->id]);

    inventoryApi($this->manager, 'PATCH', 'units/'.$this->bed->id, ['is_active' => true])
        ->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['details' => ['is_active']]]);
});

it('refuses a foreign or missing house and keeps houses apart', function () {
    $other = readyHouse('B');

    inventoryApi($this->manager, 'GET', 'rooms', houseId: $other->id)->assertForbidden();
    app('auth')->forgetGuards();
    $this->flushHeaders()->withToken($this->manager->createToken('t')->plainTextToken)
        ->getJson(apiUrl('rooms'))->assertStatus(400);

    inventoryApi($this->manager, 'POST', 'rooms', ['number' => '200', 'room_type_id' => $this->double->id])->assertCreated();
    enterTestHouse($other);

    expect(DB::connection('house')->table('rooms')->count())->toBe(0);
});
