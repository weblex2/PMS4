<?php

use App\Actions\Houses\CreateHouse;
use App\Actions\Houses\SetHouseActive;
use App\Actions\Houses\UpdateHouse;
use App\Actions\Users\SetUserActive;
use App\Models\House;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

dataset('unauthorized actors', [
    'no admin' => [fn () => User::factory()->create()],
    'inactive admin' => [fn () => User::factory()->admin()->inactive()->create()],
]);

it('denies house creation', function (Closure $makeActor) {
    $actor = $makeActor();

    expect(fn () => app(CreateHouse::class)->handle($actor, ['name' => 'Alpha']))->toThrow(AuthorizationException::class);
    expect(House::query()->count())->toBe(0);
})->with('unauthorized actors');

it('denies house updates', function (Closure $makeActor) {
    $actor = $makeActor();
    $house = House::factory()->create(['name' => 'Alpha']);

    expect(fn () => app(UpdateHouse::class)->handle($actor, $house, ['name' => 'Beta']))->toThrow(AuthorizationException::class);
    expect($house->fresh()->name)->toBe('Alpha');
})->with('unauthorized actors');

it('denies changing the house state', function (Closure $makeActor) {
    $actor = $makeActor();
    $house = House::factory()->create();

    expect(fn () => app(SetHouseActive::class)->handle($actor, $house, false))->toThrow(AuthorizationException::class);
    expect($house->fresh()->is_active)->toBeTrue();
})->with('unauthorized actors');

it('denies changing the user state', function (Closure $makeActor) {
    $actor = $makeActor();
    $user = User::factory()->create();

    expect(fn () => app(SetUserActive::class)->handle($actor, $user, false))->toThrow(AuthorizationException::class);
    expect($user->fresh()->is_active)->toBeTrue();
})->with('unauthorized actors');

it('checks the actor before the input', function (Closure $call) {
    $actor = User::factory()->create();
    $house = House::factory()->create();

    expect(fn () => $call($actor, $house))->toThrow(AuthorizationException::class);
})->with([
    'create' => [fn (User $a, House $h) => app(CreateHouse::class)->handle($a, ['name' => ''])],
    'update' => [fn (User $a, House $h) => app(UpdateHouse::class)->handle($a, $h, ['vat_id' => 'bad'])],
    'self deactivation' => [fn (User $a, House $h) => app(SetUserActive::class)->handle($a, $a, false)],
]);

it('allows an active admin to use all four actions', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $house = app(CreateHouse::class)->handle($admin, ['name' => 'Alpha']);
    app(UpdateHouse::class)->handle($admin, $house, ['city' => 'Berlin']);
    app(SetHouseActive::class)->handle($admin, $house, false);
    app(SetUserActive::class)->handle($admin, $user, false);

    expect($house->fresh()->city)->toBe('Berlin')
        ->and($house->fresh()->is_active)->toBeFalse()
        ->and($user->fresh()->is_active)->toBeFalse();
});
