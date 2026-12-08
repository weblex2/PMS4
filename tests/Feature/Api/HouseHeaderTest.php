<?php

use App\Models\House;
use App\Models\User;
use App\Services\HouseDatabase;
use App\Support\CurrentHouse;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->house = House::factory()->create();
    $this->user->houses()->attach($this->house);
    $this->token = $this->user->createToken('t')->plainTextToken;
});

function currentHouse(mixed $id, ?string $token = null)
{
    return apiGet($token ?? test()->token, 'houses/current', $id === null ? [] : ['X-House-Id' => (string) $id]);
}

it('liefert das gewählte Haus und verbindet dessen Datenbank', function () {
    app(HouseDatabase::class)->create($this->house);

    currentHouse($this->house->id)->assertOk()
        ->assertJsonPath('data.id', $this->house->id)
        ->assertJsonPath('data.name', $this->house->name)
        ->assertJsonMissingPath('data.logo_path');

    expect(app(HouseDatabase::class)->current())->toBe($this->house->databaseName())
        ->and(app(CurrentHouse::class)->house->id)->toBe($this->house->id);
});

it('verlangt die Kopfzeile ohne auf ein anderes Haus auszuweichen', function () {
    currentHouse(null)->assertStatus(400)->assertJsonPath('error.code', 'house_required');
});

it('antwortet für alle nicht erlaubten Häuser gleich', function (string $case) {
    $id = match ($case) {
        'text' => 'abc',
        'negativ' => '-1',
        'fremd' => House::factory()->create()->id,
        'inaktiv' => tap($this->house)->update(['is_active' => false])->id,
        'unbekannt' => 999999,
    };

    $response = currentHouse($id)->assertForbidden();

    expect($response->json())->toBe(['error' => ['code' => 'forbidden', 'message' => __('pms.api_error.forbidden')]]);
})->with(['text', 'negativ', 'fremd', 'inaktiv', 'unbekannt']);

it('meldet eine fehlende Haus-Datenbank', function () {
    currentHouse($this->house->id)->assertStatus(503)->assertJsonPath('error.code', 'house_unavailable');
});

it('lässt Admins in jedes aktive Haus', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $other = House::factory()->create();
    app(HouseDatabase::class)->create($other);

    currentHouse($other->id, $admin->createToken('a')->plainTextToken)->assertOk()->assertJsonPath('data.id', $other->id);
});
