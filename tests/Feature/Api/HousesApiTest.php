<?php

use App\Models\House;
use App\Models\User;

beforeEach(function () {
    config(['pms.auto_provision' => false]);

    $this->admin = User::factory()->admin()->create();
    $this->user = User::factory()->create();
    $this->own = House::factory()->create(['name' => 'Alpha', 'logo_path' => 'logos/a.png']);
    $this->foreign = House::factory()->create(['name' => 'Beta']);
    $this->inactive = House::factory()->create(['name' => 'Gamma', 'is_active' => false]);
    $this->user->houses()->sync([$this->own->id, $this->inactive->id]);

    $this->adminToken = $this->admin->createToken('a')->plainTextToken;
    $this->userToken = $this->user->createToken('u')->plainTextToken;
});

it('listet für Admins alle Häuser paginiert', function () {
    apiGet($this->adminToken, 'houses')->assertOk()
        ->assertJsonStructure(['data', 'meta' => ['current_page', 'per_page', 'total']])
        ->assertJsonPath('meta.total', 3)
        ->assertJsonMissingPath('data.0.logo_path');
});

it('listet für andere nur eigene aktive Häuser', function () {
    apiGet($this->userToken, 'houses')->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $this->own->id);
});

it('zeigt ein Haus und behandelt fremd, inaktiv und unbekannt gleich', function () {
    apiGet($this->userToken, 'houses/'.$this->own->id)->assertOk()->assertJsonPath('data.name', 'Alpha');
    apiGet($this->adminToken, 'houses/'.$this->inactive->id)->assertOk();

    foreach ([$this->foreign->id, $this->inactive->id, 999999] as $id) {
        apiGet($this->userToken, 'houses/'.$id)->assertForbidden()->assertJsonPath('error.code', 'forbidden');
    }
    apiGet($this->adminToken, 'houses/999999')->assertForbidden();
});

it('legt ein Haus an', function () {
    apiSend('POST', $this->adminToken, 'houses', ['name' => 'Neu'])->assertCreated()
        ->assertJsonPath('data.name', 'Neu')
        ->assertJsonPath('data.country', 'DE')
        ->assertJsonPath('data.is_active', true);

    expect(House::query()->where('name', 'Neu')->exists())->toBeTrue();
});

it('ändert und (de)aktiviert ein Haus', function () {
    apiSend('PATCH', $this->adminToken, 'houses/'.$this->own->id, ['city' => 'Ulm'])->assertOk()
        ->assertJsonPath('data.city', 'Ulm')
        ->assertJsonPath('data.name', 'Alpha');

    apiSend('PUT', $this->adminToken, 'houses/'.$this->own->id.'/active', ['active' => false])->assertOk()
        ->assertJsonPath('data.is_active', false);

    expect($this->own->refresh()->logo_path)->toBe('logos/a.png');
});

it('erlaubt Schreiben nur Admins, auch bei unbekannter ID', function (string $method, string $path) {
    $path = str_replace('{own}', (string) $this->own->id, $path);

    apiSend($method, $this->userToken, $path, ['name' => 'X', 'active' => false])->assertForbidden();

    expect($this->own->refresh()->name)->toBe('Alpha')
        ->and($this->own->is_active)->toBeTrue()
        ->and(House::query()->count())->toBe(3);
})->with([
    ['POST', 'houses'],
    ['PATCH', 'houses/{own}'],
    ['PATCH', 'houses/999999'],
    ['PUT', 'houses/{own}/active'],
    ['PUT', 'houses/999999/active'],
]);

it('meldet ungültige Daten mit details', function () {
    apiSend('POST', $this->adminToken, 'houses', ['country' => 'XX'])->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => ['name', 'country']]]);
    apiSend('PUT', $this->adminToken, 'houses/'.$this->own->id.'/active', ['active' => 'vielleicht'])->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => ['active']]]);
});

it('nimmt kein Logo an (D-07)', function (array $data, string $key) {
    apiSend('PATCH', $this->adminToken, 'houses/'.$this->own->id, $data + ['city' => 'Ulm'])->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => [$key]]]);
    apiSend('POST', $this->adminToken, 'houses', $data + ['name' => 'Neu'])->assertStatus(422);

    expect($this->own->refresh()->logo_path)->toBe('logos/a.png')
        ->and($this->own->city)->not->toBe('Ulm')
        ->and(House::query()->count())->toBe(3);
})->with([
    [['logo_path' => 'x.png'], 'logo_path'],
    [['logo_path' => null], 'logo_path'],
    [['logo' => 'x'], 'logo'],
]);

it('verrät bei fehlgeschlagener Bereitstellung keine Interna', function () {
    config(['pms.auto_provision' => true, 'app.debug' => true]);
    $prefix = config('pms.house_db_prefix');
    config(['pms.house_db_prefix' => 'Bad-']);

    try {
        $response = apiSend('POST', $this->adminToken, 'houses', ['name' => 'Kaputt']);
    } finally {
        config(['pms.house_db_prefix' => $prefix]);
    }

    $response->assertStatus(500)->assertExactJson(['error' => ['code' => 'server_error', 'message' => __('pms.api_error.server_error')]]);
});
