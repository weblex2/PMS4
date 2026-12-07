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
        ->and($user->fresh()->hasRole(Role::Admin->value))->toBeFalse()
        ->and($user->fresh()->is_admin)->toBeFalse();
});

it('creates admins', function () {
    $user = User::factory()->admin()->create();

    expect($user->fresh()->hasRole(Role::Admin->value))->toBeTrue()
        ->and($user->fresh()->is_admin)->toBeTrue()
        ->and($user->is_admin)->toBeTrue();
});

it('sets the flag when the admin role is given explicitly', function () {
    expect(User::factory()->withRole(Role::Admin)->create()->fresh()->is_admin)->toBeTrue();
});

it('works without seeding the roles first', function () {
    User::factory()->admin()->create();
    User::factory()->admin()->create();

    expect(User::role(Role::Admin->value)->count())->toBe(2);
});
