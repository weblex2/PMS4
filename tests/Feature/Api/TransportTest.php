<?php

use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create(['first_name' => 'Ada']);
    $this->token = $this->user->createToken('t')->plainTextToken;
});

function viaProxy(string $remote, array $headers)
{
    app('auth')->forgetGuards();

    return test()->flushHeaders()
        ->withServerVariables(['REMOTE_ADDR' => $remote])
        ->withToken(test()->token)
        ->getJson('http://localhost/api/v1/me', $headers);
}

it('liefert per HTTPS den Benutzer', function () {
    apiGet($this->token)->assertOk()->assertExactJson(['data' => [
        'id' => $this->user->id,
        'first_name' => 'Ada',
        'name' => $this->user->name,
        'email' => $this->user->email,
        'locale' => 'de',
        'is_admin' => false,
        'is_active' => true,
    ]]);
});

it('weist Klartext-HTTP ab', function () {
    $this->withToken($this->token)->getJson('http://localhost/api/v1/me')
        ->assertForbidden()->assertJsonPath('error.code', 'https_required');
});

it('glaubt X-Forwarded-Proto nur dem Proxy', function () {
    viaProxy('192.168.178.50', ['X-Forwarded-Proto' => 'https'])
        ->assertForbidden()->assertJsonPath('error.code', 'https_required');
});

it('akzeptiert HTTPS über den Proxy aus privaten Netzen', function (string $client) {
    viaProxy('192.168.178.11', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => $client])->assertOk();
})->with(['192.168.178.20', '10.1.2.3', '172.20.0.5', '100.101.102.103', 'fd7a:115c:a1e0::1']);

it('weist öffentliche Adressen ab', function (string $client) {
    viaProxy('192.168.178.11', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => $client])
        ->assertForbidden()->assertJsonPath('error.code', 'network_forbidden');
})->with(['8.8.8.8', '100.128.0.1', '2001:db8::1']);

it('schützt auch MCP und Doku', function (string $path) {
    $this->getJson('http://localhost/'.$path)->assertForbidden()->assertJsonPath('error.code', 'https_required');
})->with(['mcp', 'mcp/x', 'docs/api', 'docs/api.json', 'api/gibt-es-nicht']);

it('lässt die Oberfläche über HTTP unberührt', function () {
    $this->get('http://localhost/admin/login')->assertOk();
});
