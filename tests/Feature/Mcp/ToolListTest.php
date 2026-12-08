<?php

use App\Mcp\Servers\PmsServer;
use App\Models\User;

it('liefert dem Admin alle registrierten Tools auf der ersten Seite', function () {
    $token = User::factory()->admin()->create()->createToken('t')->plainTextToken;
    $registered = (new ReflectionClass(PmsServer::class))->getDefaultProperties()['tools'];

    $result = mcpCall($token, 'tools/list')->assertOk()->json('result');

    expect($result['tools'])->toHaveCount(count($registered))
        ->and($result)->not->toHaveKey('nextCursor');
});

it('deckelt die erste Seite erst bei 100 Tools', function () {
    $defaults = (new ReflectionClass(PmsServer::class))->getDefaultProperties();

    expect([$defaults['defaultPaginationLength'], $defaults['maxPaginationLength']])->toBe([100, 100]);
});
