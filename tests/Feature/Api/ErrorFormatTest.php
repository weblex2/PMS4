<?php

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    config(['app.debug' => true]);

    Route::get('api/_forbidden', fn () => throw new AuthorizationException('geheim'));
    Route::get('api/_missing', fn () => User::findOrFail(999999));
    Route::get('api/_invalid', fn () => request()->validate(['email' => 'required']));
    Route::get('api/_throttled', fn () => abort(429, 'geheim', ['Retry-After' => '30']));
    Route::get('api/_boom', fn () => throw new RuntimeException('geheim'));
});

it('liefert das einheitliche Fehlerformat', function (string $path, int $status, string $code) {
    $response = $this->getJson('https://localhost/'.$path)
        ->assertStatus($status)
        ->assertJsonPath('error.code', $code);

    expect(array_keys($response->json()))->toBe(['error'])
        ->and($response->json('error.message'))->toBeString()->not->toBeEmpty()
        ->and($response->getContent())->not->toContain('geheim')->not->toContain('trace');
})->with([
    ['api/v1/me', 401, 'unauthenticated'],
    ['api/_forbidden', 403, 'forbidden'],
    ['api/v1/gibt-es-nicht', 404, 'not_found'],
    ['api/_missing', 404, 'not_found'],
    ['api/_invalid', 422, 'validation_failed'],
    ['api/_throttled', 429, 'rate_limited'],
    ['api/_boom', 500, 'server_error'],
]);

it('meldet die falsche Methode', function () {
    $this->postJson(apiUrl())->assertStatus(405)->assertJsonPath('error.code', 'method_not_allowed');
});

it('nennt bei 422 die Felder', function () {
    $this->getJson('https://localhost/api/_invalid')->assertJsonStructure(['error' => ['details' => ['email']]]);
});

it('behält Retry-After', function () {
    $this->getJson('https://localhost/api/_throttled')->assertHeader('Retry-After', '30');
});

it('antwortet auch ohne JSON-Accept mit JSON', function () {
    $this->get(apiUrl())->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
});
