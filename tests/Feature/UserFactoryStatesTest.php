<?php

use App\Enums\Role;
use App\Models\User;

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
    $user = User::factory()->withRole(Role::Reception)->create();

    expect($user->fresh()->hasRole(Role::Reception->value))->toBeTrue()
        ->and($user->fresh()->is_admin)->toBeFalse();
});

it('creates admins through the flag only', function () {
    $user = User::factory()->admin()->create();

    expect($user->fresh()->is_admin)->toBeTrue()
        ->and($user->is_admin)->toBeTrue()
        ->and($user->fresh()->getRoleNames())->toBeEmpty();
});
