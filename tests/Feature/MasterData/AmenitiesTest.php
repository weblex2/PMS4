<?php

use App\Actions\MasterData\ListAmenities;
use App\Actions\MasterData\SaveAmenity;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->house = readyHouse('A');
    enterTestHouse($this->house);
    $this->actor = User::factory()->withRoleIn($this->house, startRole('Buchhaltung'))->create();
    $this->actingAs($this->actor);
    $this->save = fn (array $data, ?int $id = null) => app(SaveAmenity::class)->handle($this->actor, $this->house->id, $data, $id);
});

function amenityErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

it('creates an active amenity with an audit entry in the house database', function () {
    $amenity = ($this->save)(['name_de' => 'Balkon', 'name_en' => 'Balcony']);

    expect($amenity->is_active)->toBeTrue()
        ->and(DB::connection('house')->table('audits')->where('auditable_id', $amenity->id)->value('event'))->toBe('created')
        ->and(app(ListAmenities::class)->query($this->actor, $this->house->id)->pluck('name_de')->all())->toBe(['Balkon']);
});

it('requires both names and a german name unique per house', function () {
    expect(amenityErrors(fn () => ($this->save)([])))->toBe(['name_de', 'name_en']);

    ($this->save)(['name_de' => 'Balkon', 'name_en' => 'Balcony']);

    expect(amenityErrors(fn () => ($this->save)(['name_de' => 'Balkon', 'name_en' => 'x'])))->toBe(['name_de']);
});

it('writes only into the selected house', function () {
    ($this->save)(['name_de' => 'Balkon', 'name_en' => 'Balcony']);
    enterTestHouse(readyHouse('B'));

    expect(DB::connection('house')->table('amenities')->count())->toBe(0);
});

it('changes only the keys that were sent', function () {
    $amenity = ($this->save)(['name_de' => 'Balkon', 'name_en' => 'Balcony', 'is_active' => false]);

    $changed = ($this->save)(['name_en' => 'Terrace'], $amenity->id)->fresh();

    expect([$changed->name_de, $changed->name_en, $changed->is_active])->toBe(['Balkon', 'Terrace', false])
        ->and(amenityErrors(fn () => ($this->save)(['name_de' => ''], $amenity->id)))->toBe(['name_de'])
        ->and(amenityErrors(fn () => ($this->save)(['name_de' => 'Balkon'], $amenity->id)))->toBe([]);
});

it('refuses saving without the manage right', function () {
    $this->actor = User::factory()->withRoleIn($this->house, startRole('Rezeption'))->create();

    ($this->save)(['name_de' => 'Balkon', 'name_en' => 'Balcony']);
})->throws(AuthorizationException::class);
