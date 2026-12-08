<?php

use App\Actions\Tokens\CreateToken;
use App\Actions\Tokens\RevokeToken;
use App\Models\Audit;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->admin = User::factory()->create(['is_admin' => true]);
});

it('lässt den Benutzer selbst und aktive Admins erstellen und widerrufen', function (string $who) {
    $actor = $who === 'self' ? $this->user : $this->admin;

    $new = app(CreateToken::class)->handle($actor, $this->user, 'Laptop');

    expect($new->plainTextToken)->not->toBeEmpty()
        ->and($new->accessToken->tokenable_id)->toBe($this->user->id)
        ->and($new->accessToken->expires_at)->toBeNull();

    app(RevokeToken::class)->handle($actor, $new->accessToken);

    expect(PersonalAccessToken::count())->toBe(0);
})->with(['self', 'admin']);

it('weist fremde Benutzer und inaktive Akteure ab', function (array $actorState, bool $self) {
    $actor = $self ? $this->user : User::factory()->create();
    $actor->forceFill($actorState)->save();
    $existing = $this->user->createToken('alt')->accessToken;

    expect(fn () => app(CreateToken::class)->handle($actor, $this->user, 'x'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(RevokeToken::class)->handle($actor, $existing))->toThrow(AuthorizationException::class)
        ->and(PersonalAccessToken::count())->toBe(1);
})->with([
    'fremd' => [[], false],
    'inaktiv selbst' => [['is_active' => false], true],
    'inaktiver Admin' => [['is_admin' => true, 'is_active' => false], false],
]);

it('verlangt einen Namen mit höchstens 100 Zeichen', function (string $name) {
    expect(fn () => app(CreateToken::class)->handle($this->user, $this->user, $name))->toThrow(ValidationException::class)
        ->and(PersonalAccessToken::count())->toBe(0);
})->with(['leer' => '', 'nur Leerzeichen' => '   ', 'zu lang' => str_repeat('a', 101)]);

it('protokolliert Erstellen und Widerruf ohne Hash und Klartext', function () {
    $this->actingAs($this->admin);

    $new = app(CreateToken::class)->handle($this->admin, $this->user, 'Laptop');
    $hash = $new->accessToken->token;
    app(RevokeToken::class)->handle($this->admin, $new->accessToken);

    $created = Audit::query()->where('event', 'token_created')->sole();
    $revoked = Audit::query()->where('event', 'token_revoked')->sole();
    $values = ['name' => 'Laptop', 'user_id' => $this->user->id];

    expect($created->new_values)->toEqual($values)
        ->and($revoked->old_values)->toEqual($values)
        ->and($created->user_id)->toBe($this->admin->id);

    $dump = Audit::all()->toJson();
    expect($dump)->not->toContain($hash)
        ->and($dump)->not->toContain(explode('|', $new->plainTextToken)[1]);
});

it('weist den Token nach dem Widerruf mit 401 ab', function () {
    Route::middleware(['web', 'auth:sanctum'])->get('/api/_token-probe', fn () => ['ok' => true]);
    $new = app(CreateToken::class)->handle($this->user, $this->user, 'Laptop');

    $this->withToken($new->plainTextToken)->getJson('https://localhost/api/_token-probe')->assertOk();

    app(RevokeToken::class)->handle($this->user, $new->accessToken);
    app('auth')->forgetGuards();

    $this->withToken($new->plainTextToken)->getJson('https://localhost/api/_token-probe')->assertUnauthorized();
});
