<?php

use App\Models\AccessRole;
use App\Models\House;
use App\Models\Language;
use App\Models\Translation;
use App\Models\User;
use App\Support\I18n\Languages;

beforeEach(function () {
    app()->setLocale('de');
    Languages::forget();
    $house = House::factory()->create();
    $this->admin = User::factory()->admin()->create()->createToken('t')->plainTextToken;
    $this->translator = User::factory()->withRoleIn($house, AccessRole::factory()->withPermissions(['translations.manage'])->create())
        ->create()->createToken('t')->plainTextToken;
    $this->plain = User::factory()->withRoleIn($house, AccessRole::factory()->withPermissions(['users.view'])->create())
        ->create()->createToken('t')->plainTextToken;
});

function trApiEntry($response, string $group, string $key): ?array
{
    return collect($response->json('data'))->first(fn ($e) => $e['group'] === $group && $e['key'] === $key);
}

it('lists translations with search for admins and translators, not for others', function (string $who) {
    $res = apiGet($this->{$who}, 'translations?search=nav.houses')->assertOk();

    expect(trApiEntry($res, 'pms', 'nav.houses')['values']['de'])
        ->toBe(['file' => 'Häuser', 'db' => null, 'effective' => 'Häuser', 'status' => 'file']);
})->with(['admin', 'translator']);

it('forbids every translation route without the right', function () {
    apiGet($this->plain, 'translations')->assertForbidden();
    apiSend('PUT', $this->plain, 'translations', ['group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de', 'value' => 'X'])->assertForbidden();
    apiSend('POST', $this->plain, 'translations/reset', ['group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de'])->assertForbidden();
    apiSend('POST', $this->plain, 'languages', ['code' => 'fr', 'name' => 'Français'])->assertForbidden();
    apiSend('PATCH', $this->plain, 'languages/'.Language::query()->where('code', 'en')->value('id'), ['name' => 'X'])->assertForbidden();

    expect(Translation::query()->count())->toBe(0)
        ->and(Language::query()->pluck('name', 'code')->all())->toBe(['de' => 'Deutsch', 'en' => 'English']);
});

it('saves a text, lists it as db and resets it to the file value', function () {
    apiSend('PUT', $this->translator, 'translations', ['group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de', 'value' => 'Objekte'])
        ->assertOk()->assertJsonPath('data.values.de.status', 'db')->assertJsonPath('data.values.de.effective', 'Objekte');

    expect(trApiEntry(apiGet($this->translator, 'translations?search=nav.houses'), 'pms', 'nav.houses')['values']['de'])
        ->toMatchArray(['db' => 'Objekte', 'status' => 'db']);

    apiSend('POST', $this->translator, 'translations/reset', ['namespace' => '*', 'group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de'])
        ->assertOk()->assertJsonPath('data.values.de.status', 'file')->assertJsonPath('data.values.de.effective', 'Häuser');

    expect(Translation::query()->count())->toBe(0);
});

it('rejects a value without the placeholder with a field error', function () {
    apiSend('PUT', $this->admin, 'translations', ['group' => 'validation', 'key' => 'required', 'locale' => 'de', 'value' => 'Pflichtfeld'])
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['value']]]);

    expect(Translation::query()->count())->toBe(0);
});

it('filters keys missing in a language', function () {
    apiSend('POST', $this->admin, 'languages', ['code' => 'fr', 'name' => 'Français'])->assertSuccessful();

    $data = apiGet($this->admin, 'translations?missing=fr&search=nav.houses')->assertOk()->json('data');

    expect($data)->not->toBeEmpty()
        ->and(collect($data)->pluck('values.fr.status')->unique()->all())->toBe(['missing']);
});

it('lists languages for every active user', function () {
    apiGet($this->plain, 'languages')->assertOk()
        ->assertJsonPath('data.0.code', 'de')->assertJsonPath('data.1.code', 'en');
});

it('creates and patches languages; patch changes only sent fields', function () {
    $id = apiSend('POST', $this->translator, 'languages', ['code' => 'fr', 'name' => 'Francais', 'is_active' => false])
        ->assertSuccessful()->assertJsonPath('data.code', 'fr')->json('data.id');

    apiSend('PATCH', $this->translator, "languages/{$id}", ['name' => 'Français'])
        ->assertOk()->assertJsonPath('data.name', 'Français')->assertJsonPath('data.is_active', false);

    apiSend('PATCH', $this->translator, "languages/{$id}", ['code' => 'es'])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['code']]]);
});
