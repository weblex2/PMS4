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
        ->and($user->fresh()->hasRole(Role::Admin->value))->toBeFalse();
});

it('creates admins', function () {
    $user = User::factory()->admin()->create();

    expect($user->fresh()->hasRole(Role::Admin->value))->toBeTrue();
});

it('works without seeding the roles first', function () {
    User::factory()->admin()->create();
    User::factory()->admin()->create();

    expect(User::role(Role::Admin->value)->count())->toBe(2);
});
