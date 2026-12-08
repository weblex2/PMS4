<?php

use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create(['locale' => 'en']);
});

it('begrenzt je Token', function () {
    config(['pms.api_rate_limit' => 2]);
    $first = $this->user->createToken('a')->plainTextToken;
    $second = $this->user->createToken('b')->plainTextToken;

    apiGet($first)->assertOk();
    apiGet($first)->assertOk();
    apiGet($first)->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertJsonPath('error.code', 'rate_limited')
        ->assertJsonPath('error.message', 'Too many requests. Please retry later.');
    apiGet($second)->assertOk();
});

it('erlaubt standardmäßig 120 Aufrufe je Minute', function () {
    expect(config('pms.api_rate_limit'))->toBe(120);

    apiGet($this->user->createToken('a')->plainTextToken)->assertHeader('X-RateLimit-Limit', '120');
});
