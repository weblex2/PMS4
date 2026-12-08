<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    Route::middleware(['web', 'auth:sanctum'])->get('/api/_token-probe', fn () => ['id' => auth()->id()]);

    $this->user = User::factory()->create();
});

function probe(?string $plain = null)
{
    app('auth')->forgetGuards();

    $test = test()->flushHeaders();

    return ($plain ? $test->withToken($plain) : $test)->getJson('https://localhost/api/_token-probe');
}

it('ignoriert Sessions und lässt Tokens nicht ablaufen (D-02)', function () {
    expect(config('sanctum.guard'))->toBe([])
        ->and(config('sanctum.expiration'))->toBeNull();
});

it('akzeptiert einen gültigen Token', function () {
    probe($this->user->createToken('t')->plainTextToken)->assertOk()->assertJson(['id' => $this->user->id]);
});

it('weist Anfragen ohne Token ab', function () {
    probe()->assertUnauthorized();
});

it('weist widerrufene Tokens ab', function () {
    $token = $this->user->createToken('t');
    probe($token->plainTextToken)->assertOk();

    $token->accessToken->delete();

    probe($token->plainTextToken)->assertUnauthorized();
});

it('weist Tokens inaktiver Benutzer ab', function () {
    $plain = $this->user->createToken('t')->plainTextToken;
    $this->user->update(['is_active' => false]);

    probe($plain)->assertUnauthorized();
});

it('lässt eine Web-Session ohne Token nicht gelten', function () {
    $this->actingAs($this->user, 'web')->getJson('https://localhost/api/_token-probe')->assertUnauthorized();
});

it('akzeptiert einen ein Jahr alten Token', function () {
    $plain = $this->user->createToken('t')->plainTextToken;
    $this->travel(366)->days();

    probe($plain)->assertOk();
});
