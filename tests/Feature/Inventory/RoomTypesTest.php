<?php

use App\Actions\Inventory\ListRoomTypes;
use App\Actions\Inventory\SaveRoomType;
use App\Filament\Resources\RoomTypes\Pages\CreateRoomType;
use App\Filament\Resources\RoomTypes\Pages\EditRoomType;
use App\Filament\Resources\RoomTypes\RoomTypeResource;
use App\Models\House\Amenity;
use App\Models\House\Room;
use App\Models\House\RoomType;
use App\Models\House\Unit;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->house = readyHouse('A');
    enterTestHouse($this->house);
    $this->actor = User::factory()->withRoleIn($this->house, startRole('Buchhaltung'))->create();
    $this->actingAs($this->actor);
    $this->save = fn (array $data, ?int $id = null) => app(SaveRoomType::class)->handle($this->actor, $this->house->id, $data, $id);
    $this->data = ['code' => 'DZ', 'name_de' => 'Doppelzimmer', 'name_en' => 'Double', 'max_occupancy' => 2];
    $this->amenity = Amenity::create(['name_de' => 'Balkon', 'name_en' => 'Balcony']);
});

function roomTypeErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

it('validates required fields, unique code, occupancy range and amenity ids', function () {
    expect(roomTypeErrors(fn () => ($this->save)([])))->toBe(['code', 'name_de', 'name_en', 'max_occupancy']);

    $type = ($this->save)($this->data);

    expect($type->is_dorm)->toBeFalse()
        ->and($type->is_active)->toBeTrue()
        ->and(roomTypeErrors(fn () => ($this->save)($this->data)))->toBe(['code'])
        ->and(roomTypeErrors(fn () => ($this->save)(['max_occupancy' => 0], $type->id)))->toBe(['max_occupancy'])
        ->and(roomTypeErrors(fn () => ($this->save)(['max_occupancy' => 101], $type->id)))->toBe(['max_occupancy'])
        ->and(roomTypeErrors(fn () => ($this->save)(['amenity_ids' => [999]], $type->id)))->toBe(['amenity_ids.0'])
        ->and(app(ListRoomTypes::class)->query($this->actor, $this->house->id)->pluck('code')->all())->toBe(['DZ']);
});

it('audits amenity changes and follows the patch rule', function () {
    $type = ($this->save)([...$this->data, 'amenity_ids' => [$this->amenity->id]]);
    ($this->save)(['name_en' => 'Twin'], $type->id);

    expect($type->amenities()->count())->toBe(1);

    ($this->save)(['amenity_ids' => []], $type->id);
    $audit = DB::connection('house')->table('audits')->where('auditable_type', $type->getMorphClass())->orderByDesc('id')->first();

    expect($type->amenities()->count())->toBe(0)
        ->and(json_decode($audit->old_values, true))->toBe(['amenity_ids' => [$this->amenity->id]])
        ->and(json_decode($audit->new_values, true))->toBe(['amenity_ids' => []]);
});

it('keeps a dorm type while its rooms have active beds', function () {
    $type = ($this->save)([...$this->data, 'is_dorm' => true]);
    $room = Room::create(['number' => '1', 'room_type_id' => $type->id]);
    $bed = Unit::create(['room_id' => $room->id, 'kind' => 'bed', 'label' => 'A']);

    expect(roomTypeErrors(fn () => ($this->save)(['is_dorm' => false], $type->id)))->toBe(['is_dorm']);

    $bed->update(['is_active' => false]);

    expect(($this->save)(['is_dorm' => false], $type->id)->is_dorm)->toBeFalse();
});

it('refuses saving without the manage right', function () {
    $this->actor = User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create();

    ($this->save)($this->data);
})->throws(AuthorizationException::class);

it('creates and edits in the panel and returns to the overview', function () {
    Livewire::test(CreateRoomType::class)->fillForm([...$this->data, 'amenity_ids' => [$this->amenity->id]])
        ->call('create')->assertHasNoFormErrors()->assertRedirect(RoomTypeResource::getUrl('index'));
    $type = RoomType::query()->firstOrFail();
    $this->amenity->update(['is_active' => false]);

    Livewire::test(EditRoomType::class, ['record' => $type->id])->fillForm(['name_en' => 'Twin'])
        ->call('save')->assertHasNoFormErrors()->assertRedirect(RoomTypeResource::getUrl('index'));

    expect($type->amenities()->count())->toBe(1);

    Livewire::test(CreateRoomType::class)->fillForm($this->data)->call('create')->assertHasFormErrors(['code']);
});
