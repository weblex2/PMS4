<?php

use App\Models\Audit;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create(['first_name' => 'Ada']);
    $this->new = $this->user->createToken('t');
    $this->token = $this->new->plainTextToken;
});

function mcpLog()
{
    return Audit::query()->where('event', 'mcp_access')->orderBy('id')->get();
}

it('weist Aufrufe ohne Token mit 401 ab, auch ohne Accept json', function () {
    $this->call('POST', 'https://localhost/mcp', content: '{"jsonrpc":"2.0","id":1,"method":"tools/list"}')
        ->assertUnauthorized()->assertHeaderMissing('Location')->assertJsonPath('error.code', 'unauthenticated');

    expect(mcpLog())->toBeEmpty();
});

it('weist Klartext-HTTP ab', function () {
    $this->withToken($this->token)->postJson('http://localhost/mcp', [])
        ->assertForbidden()->assertJsonPath('error.code', 'https_required');
});

it('weist inaktive Benutzer ab', function () {
    $this->user->update(['is_active' => false]);

    mcpCall($this->token, 'tools/list')->assertUnauthorized();
});

it('liefert mit whoami den Token-Benutzer', function () {
    mcpCall($this->token, 'tools/call', ['name' => 'whoami'])->assertOk()
        ->assertJsonPath('result.isError', false)
        ->assertJsonPath('result.structuredContent.data.id', $this->user->id)
        ->assertJsonPath('result.structuredContent.data.first_name', 'Ada')
        ->assertJsonMissingPath('result.structuredContent.data.password');
});

it('protokolliert Methode, Tool und Fehler ohne Argumente', function () {
    mcpCall($this->token, 'tools/list')->assertOk();
    mcpCall($this->token, 'tools/call', ['name' => 'whoami', 'arguments' => ['q' => 'geheim']])->assertOk();
    mcpCall($this->token, 'tools/call', ['name' => 'gibt-es-nicht', 'arguments' => ['q' => 'geheim']]);

    $log = mcpLog();

    expect($log->pluck('new_values')->all())->toBe([
        ['action' => 'tools/list', 'tool' => null, 'error' => false, 'status' => 200, 'house_id' => null],
        ['action' => 'tools/call', 'tool' => 'whoami', 'error' => false, 'status' => 200, 'house_id' => null],
        ['action' => 'tools/call', 'tool' => 'gibt-es-nicht', 'error' => true, 'status' => 400, 'house_id' => null],
    ])
        ->and($log->first()->user_id)->toBe($this->user->id)
        ->and((int) $log->first()->auditable_id)->toBe($this->new->accessToken->id)
        ->and($log->toJson())->not->toContain('geheim')->not->toContain($this->token);
});

it('teilt das Limit mit REST und protokolliert den 429', function () {
    config(['pms.api_rate_limit' => 1]);

    apiGet($this->token)->assertOk();
    mcpCall($this->token, 'tools/call', ['name' => 'whoami'])->assertStatus(429);

    expect(mcpLog()->sole()->new_values['status'])->toBe(429)
        ->and(mcpLog()->sole()->new_values['error'])->toBeTrue();
});
