<?php

use App\Models\Audit;
use App\Models\House;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->new = $this->user->createToken('t');
    $this->token = $this->new->plainTextToken;
});

function accessLog()
{
    return Audit::query()->where('event', 'api_access')->orderBy('id')->get();
}

it('protokolliert Benutzer, Token, Route und Status ohne Geheimnisse', function () {
    apiGet($this->token, 'me?q=geheim', ['X-Other' => 'geheim'])->assertOk();

    $entry = accessLog()->sole();

    expect($entry->user_id)->toBe($this->user->id)
        ->and($entry->auditable_type)->toBe($this->new->accessToken->getMorphClass())
        ->and((int) $entry->auditable_id)->toBe($this->new->accessToken->id)
        ->and($entry->old_values)->toBeNull()
        ->and($entry->new_values)->toBe(['action' => 'GET api/v1/me', 'status' => 200, 'house_id' => null])
        ->and(json_encode($entry->getAttributes()))->not->toContain('geheim')->not->toContain($this->token);
});

it('protokolliert auch abgewiesene Aufrufe', function () {
    apiGet($this->token, 'houses/current', ['X-House-Id' => '999999'])->assertForbidden();

    expect(accessLog()->sole()->new_values)->toBe(['action' => 'GET api/v1/houses/current', 'status' => 403, 'house_id' => null]);
});

it('protokolliert den durch das Limit abgewiesenen Aufruf', function () {
    config(['pms.api_rate_limit' => 1]);

    apiGet($this->token)->assertOk();
    apiGet($this->token)->assertStatus(429);

    expect(accessLog()->pluck('new_values.status')->all())->toBe([200, 429]);
});

it('protokolliert das gewählte Haus', function () {
    $house = House::factory()->create();
    $this->user->houses()->attach($house);
    app(App\Services\HouseDatabase::class)->create($house);

    apiGet($this->token, 'houses/current', ['X-House-Id' => (string) $house->id])->assertOk();

    expect(accessLog()->sole()->new_values['house_id'])->toBe($house->id);
});

it('protokolliert Aufrufe ohne gültigen Token nicht', function () {
    apiGet(null)->assertUnauthorized();
    apiGet('1|falsch')->assertUnauthorized();

    expect(accessLog())->toBeEmpty();
});
