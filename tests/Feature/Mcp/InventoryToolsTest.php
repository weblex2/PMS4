<?php

use App\Mcp\Servers\PmsServer;
use App\Mcp\Tools\Inventory\AddBed;
use App\Mcp\Tools\Inventory\ListRooms;
use App\Mcp\Tools\Inventory\ListRoomTypes;
use App\Mcp\Tools\Inventory\ListUnits;
use App\Mcp\Tools\Inventory\SaveRoom;
use App\Mcp\Tools\Inventory\SaveRoomType;
use App\Mcp\Tools\Inventory\UpdateUnit;
use App\Models\AccessRole;
use App\Models\House\Room;
use App\Models\House\RoomType;
use App\Models\House\Unit;
use App\Models\User;

beforeEach(function () {
    $this->house = readyHouse('A');
    enterTestHouse($this->house);
    $this->manager = User::factory()->withRoleIn($this->house, startRole('Buchhaltung'))->create();
    $this->viewer = User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create();
    $this->nobody = User::factory()->withRoleIn($this->house, AccessRole::factory()->create())->create();
    $this->dorm = RoomType::create(['code' => 'DORM', 'name_de' => 'Saal', 'name_en' => 'Dorm', 'max_occupancy' => 8, 'is_dorm' => true]);
    $this->room = Room::create(['number' => '101', 'room_type_id' => $this->dorm->id]);
    $this->bed = Unit::create(['room_id' => $this->room->id, 'kind' => 'bed', 'label' => 'A']);
});

function inventoryTool(User $user, string $tool, array $arguments = [], ?int $houseId = null)
{
    return PmsServer::actingAs($user)->tool($tool, ['house_id' => $houseId ?? test()->house->id] + $arguments);
}

it('lists with the view right only and refuses a foreign house', function (string $tool, string $see) {
    $other = readyHouse('B');

    inventoryTool($this->viewer, $tool)->assertOk()->assertSee($see);
    inventoryTool($this->nobody, $tool)->assertHasErrors();
    inventoryTool($this->viewer, $tool, houseId: $other->id)->assertHasErrors();
})->with([[ListRoomTypes::class, 'Dorm'], [ListRooms::class, '101'], [ListUnits::class, 'bed']]);

it('writes with the manage right only and refuses a foreign house', function (string $tool, Closure $arguments) {
    $other = readyHouse('B');

    inventoryTool($this->viewer, $tool, $arguments->call($this))->assertHasErrors();
    inventoryTool($this->manager, $tool, $arguments->call($this), $other->id)->assertHasErrors();
    enterTestHouse($this->house);
    inventoryTool($this->manager, $tool, $arguments->call($this))->assertOk();
})->with([
    'create type' => [SaveRoomType::class, fn () => ['code' => 'EZ', 'name_de' => 'E', 'name_en' => 'S', 'max_occupancy' => 1]],
    'change type' => [SaveRoomType::class, fn () => ['id' => $this->dorm->id, 'name_en' => 'x']],
    'create room' => [SaveRoom::class, fn () => ['number' => '102', 'room_type_id' => $this->dorm->id]],
    'change room' => [SaveRoom::class, fn () => ['id' => $this->room->id, 'floor' => 2]],
    'add bed' => [AddBed::class, fn () => ['room_id' => $this->room->id, 'label' => 'B']],
    'change unit' => [UpdateUnit::class, fn () => ['id' => $this->bed->id, 'is_active' => false]],
]);
