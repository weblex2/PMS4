<?php

use App\Actions\Inventory\AddBed;
use App\Actions\Inventory\ListUnits;
use App\Actions\Inventory\SaveRoom;
use App\Actions\Inventory\UpdateUnit;
use App\Filament\Resources\Rooms\Pages\CreateRoom;
use App\Filament\Resources\Rooms\Pages\EditRoom;
use App\Filament\Resources\Rooms\RelationManagers\BedsRelationManager;
use App\Filament\Resources\Rooms\RoomResource;
use App\Models\House\Room;
use App\Models\House\RoomType;
use App\Models\House\Unit;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->house = readyHouse('A');
    enterTestHouse($this->house);
    $this->actor = User::factory()->withRoleIn($this->house, startRole('Buchhaltung'))->create();
    $this->actingAs($this->actor);
    $type = fn (string $code, bool $dorm) => RoomType::create(
        ['code' => $code, 'name_de' => $code, 'name_en' => $code, 'max_occupancy' => 8, 'is_dorm' => $dorm]
    );
    $this->dorm = $type('DORM', true);
    $this->double = $type('DZ', false);
    $this->save = fn (array $data, ?int $id = null) => app(SaveRoom::class)->handle($this->actor, $this->house->id, $data, $id);
    $this->bed = fn (Room $room, string $label) => app(AddBed::class)->handle($this->actor, $this->house->id, $room->id, ['label' => $label]);
    $this->unit = fn (Unit $unit, array $data) => app(UpdateUnit::class)->handle($this->actor, $this->house->id, $unit->id, $data);
});

function roomErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

it('creates a room with exactly one room unit and keeps its label in sync', function () {
    $room = ($this->save)(['number' => '101', 'room_type_id' => $this->double->id]);

    expect($room->gender)->toBe('mixed')
        ->and($room->units()->get(['kind', 'label'])->toArray())->toBe([['kind' => 'room', 'label' => '101']]);

    ($this->save)(['number' => '102'], $room->id);

    expect($room->units()->pluck('label')->all())->toBe(['102'])
        ->and(roomErrors(fn () => ($this->save)(['number' => '102', 'room_type_id' => $this->double->id])))->toBe(['number'])
        ->and(roomErrors(fn () => ($this->save)(['gender' => 'other'], $room->id)))->toBe(['gender'])
        ->and(roomErrors(fn () => ($this->save)(['room_type_id' => 999], $room->id)))->toBe(['room_type_id']);
});

it('changes only the sent fields', function () {
    $room = ($this->save)(['number' => '1', 'room_type_id' => $this->dorm->id, 'gender' => 'female', 'is_active' => false]);
    $changed = ($this->save)(['floor' => 2], $room->id)->fresh();

    expect([$changed->number, $changed->floor, $changed->room_type_id, $changed->gender, $changed->is_active])
        ->toBe(['1', 2, $this->dorm->id, 'female', false]);
});

it('adds beds only to dorms with a label unique per room', function () {
    $dorm = ($this->save)(['number' => '1', 'room_type_id' => $this->dorm->id]);
    $double = ($this->save)(['number' => '2', 'room_type_id' => $this->double->id]);
    ($this->bed)($dorm, 'A');

    expect(roomErrors(fn () => ($this->bed)($dorm, 'A')))->toBe(['label'])
        ->and(roomErrors(fn () => ($this->bed)($dorm, '')))->toBe(['label'])
        ->and(roomErrors(fn () => ($this->bed)($double, 'A')))->toBe(['label'])
        ->and(roomErrors(fn () => ($this->save)(['room_type_id' => $this->double->id], $dorm->id)))->toBe(['room_type_id']);
});

it('protects the room unit and refuses reactivating a bed outside a dorm', function () {
    $room = ($this->save)(['number' => '1', 'room_type_id' => $this->dorm->id]);
    $bed = ($this->bed)($room, 'A');
    $roomUnit = $room->units()->where('kind', 'room')->first();

    expect(roomErrors(fn () => ($this->unit)($roomUnit, ['is_active' => false])))->toBe(['is_active'])
        ->and(roomErrors(fn () => ($this->unit)($roomUnit, ['label' => 'x'])))->toBe(['label']);

    ($this->unit)($bed, ['is_active' => false]);
    ($this->unit)($bed->fresh(), ['label' => 'B']);

    expect($bed->fresh()->is_active)->toBeFalse();

    ($this->save)(['room_type_id' => $this->double->id], $room->id);

    expect(roomErrors(fn () => ($this->unit)($bed->fresh(), ['is_active' => true])))->toBe(['is_active']);
});

it('makes units of an inactive room not bookable and restores the previous state', function () {
    $room = ($this->save)(['number' => '1', 'room_type_id' => $this->dorm->id]);
    ($this->bed)($room, 'A');
    ($this->unit)(($this->bed)($room, 'B'), ['is_active' => false]);
    $bookable = fn () => Unit::query()->bookable()->orderBy('label')->pluck('label')->all();

    ($this->save)(['is_active' => false], $room->id);
    expect($bookable())->toBe([]);

    ($this->save)(['is_active' => true], $room->id);
    expect($bookable())->toBe(['1', 'A']);
});

it('keeps data in the house database and allows the same number elsewhere', function () {
    ($this->save)(['number' => '1', 'room_type_id' => $this->double->id]);
    enterTestHouse(readyHouse('B'));

    expect(DB::connection('house')->table('rooms')->count())->toBe(0)
        ->and(DB::connection('house')->table('units')->count())->toBe(0);
});

it('lists units with the block right but saves only with the manage right', function () {
    $this->actor = User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create();

    expect(app(ListUnits::class)->query($this->actor, $this->house->id)->count())->toBe(0);

    ($this->save)(['number' => '1', 'room_type_id' => $this->double->id]);
})->throws(AuthorizationException::class);

it('maintains rooms and beds in the panel', function () {
    Livewire::test(CreateRoom::class)->fillForm(['number' => '1', 'room_type_id' => $this->dorm->id])
        ->call('create')->assertHasNoFormErrors()->assertRedirect(RoomResource::getUrl('index'));
    $room = Room::query()->firstOrFail();
    Livewire::test(EditRoom::class, ['record' => $room->id])->fillForm(['floor' => 1])
        ->call('save')->assertHasNoFormErrors()->assertRedirect(RoomResource::getUrl('index'));

    $beds = Livewire::test(BedsRelationManager::class, ['ownerRecord' => $room, 'pageClass' => EditRoom::class]);
    $beds->callAction(TestAction::make('addBed')->table(), ['label' => 'A'])->assertHasNoFormErrors();
    $bed = $room->beds()->firstOrFail();
    $beds->callAction(TestAction::make('toggleActive')->table($bed));

    expect($bed->fresh()->is_active)->toBeFalse();

    $beds->callAction(TestAction::make('addBed')->table(), ['label' => 'A'])->assertHasFormErrors(['label']);
});

it('refuses assigning an inactive room type but keeps an already assigned one', function () {
    $room = ($this->save)(['number' => '101', 'room_type_id' => $this->double->id]);
    $this->double->update(['is_active' => false]);
    $this->dorm->update(['is_active' => false]);

    expect(roomErrors(fn () => ($this->save)(['number' => '102', 'room_type_id' => $this->double->id])))->toBe(['room_type_id'])
        ->and(roomErrors(fn () => ($this->save)(['room_type_id' => $this->dorm->id], $room->id)))->toBe(['room_type_id'])
        ->and(roomErrors(fn () => ($this->save)(['room_type_id' => $this->double->id, 'floor' => 2], $room->id)))->toBe([]);
});
