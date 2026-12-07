<?php

use App\Models\House;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('creates active german users by default', function () {
    $user = User::factory()->make();

    expect($user->is_active)->toBeTrue()
        ->and($user->locale)->toBe('de');
});

it('creates inactive users', function () {
    $user = User::factory()->inactive()->create();

    expect($user->fresh()->is_active)->toBeFalse();
});

it('creates users with a given role', function () {
    $house = House::factory()->create();
    $user = User::factory()->withRoleIn($house, startRole('Rezeption'))->create();

    expect($user->rolesInHouse($house->id)->pluck('name')->all())->toBe(['Rezeption'])
        ->and($user->hasHouse($house))->toBeTrue()
        ->and($user->fresh()->is_admin)->toBeFalse();
});

it('creates admins through the flag only', function () {
    $user = User::factory()->admin()->create();

    expect($user->fresh()->is_admin)->toBeTrue()
        ->and($user->is_admin)->toBeTrue()
        ->and(DB::table('user_house_roles')->count())->toBe(0);
});
