<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

/** Doku-Aufruf per HTTPS, optional mit Token. */
function docs(string $path, ?string $token = null)
{
    app('auth')->forgetGuards();
    $test = test()->flushHeaders();

    return ($token ? $test->withToken($token) : $test)->getJson('https://localhost/'.$path);
}

dataset('doku', ['docs/api', 'docs/api.json']);
dataset('umgebung', ['testing', 'local']);

beforeEach(function () {
    $this->user = User::factory()->create();
});

it('weist Gäste ab', function (string $path, string $env) {
    app()->instance('env', $env);

    docs($path)->assertUnauthorized();
})->with('doku', 'umgebung');

it('weist inaktive Benutzer mit Sitzung ab', function (string $path, string $env) {
    app()->instance('env', $env);
    $inactive = User::factory()->create(['is_active' => false]);

    $this->actingAs($inactive, 'web')->get('https://localhost/'.$path)->assertForbidden();
})->with('doku', 'umgebung');

it('weist das Token eines inaktiven Benutzers ab', function (string $path) {
    $token = $this->user->createToken('t')->plainTextToken;
    $this->user->update(['is_active' => false]);

    docs($path, $token)->assertUnauthorized();
})->with('doku');

it('lässt eine aktive Web-Sitzung zu', function (string $path, string $env) {
    app()->instance('env', $env);

    $this->actingAs($this->user, 'web')->get('https://localhost/'.$path)->assertOk();
})->with('doku', 'umgebung');

it('lässt ein gültiges Token zu', function (string $path) {
    docs($path, $this->user->createToken('t')->plainTextToken)->assertOk();
})->with('doku');

it('weist Klartext-HTTP ab', function (string $path) {
    $this->actingAs($this->user, 'web')->get('http://localhost/'.$path)->assertForbidden();
})->with('doku');

it('führt jede API-Route mit Methode, Bearer-Schema und Haus-Header', function () {
    $doc = docs('docs/api.json', $this->user->createToken('t')->plainTextToken)->assertOk()->json();

    expect(collect($doc['components']['securitySchemes'])->contains(
        fn (array $scheme) => $scheme['type'] === 'http' && $scheme['scheme'] === 'bearer',
    ))->toBeTrue()->and($doc['security'])->not->toBeEmpty();

    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'));
    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        $path = substr($route->uri(), strlen('api/v1'));

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $operation = $doc['paths'][$path][strtolower($method)] ?? null;
            expect($operation)->not->toBeNull("{$method} {$path} fehlt");

            $header = collect($operation['parameters'] ?? [])->firstWhere('name', 'X-House-Id');
            $bound = in_array(App\Http\Middleware\ResolveApiHouse::class, $route->gatherMiddleware(), true);

            expect($header !== null)->toBe($bound, "{$method} {$path}: X-House-Id");
        }
    }
});

it('beschreibt die Eingaben der schreibenden Endpunkte', function (string $method, string $path, array $fields) {
    $doc = docs('docs/api.json', $this->user->createToken('t')->plainTextToken)->json();

    $schema = $doc['paths'][$path][$method]['requestBody']['content']['application/json']['schema'];
    if (isset($schema['$ref'])) {
        $schema = $doc['components']['schemas'][basename($schema['$ref'])];
    }

    expect(array_keys($schema['properties']))->toEqualCanonicalizing($fields);
})->with(function () {
    $house = ['name', 'street', 'zip', 'city', 'country', 'tax_number', 'vat_id', 'currency', 'timezone', 'check_in_time', 'check_out_time', 'is_active'];
    $user = ['first_name', 'name', 'email', 'locale', 'is_active', 'houses'];

    return [
        ['post', '/houses', $house],
        ['patch', '/houses/{id}', $house],
        ['put', '/houses/{id}/active', ['active']],
        ['post', '/users', $user],
        ['patch', '/users/{id}', [...$user, 'confirm_house_removal']],
        ['put', '/users/{id}/active', ['active']],
        ['put', '/house-users/{id}/roles', ['role_ids']],
        ['put', '/house-users/{id}/rights/{permission}', ['effect']],
    ];
});
