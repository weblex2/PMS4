<?php

use App\Actions\Houses\AccessibleHouses;
use App\Models\House;
use App\Models\User;

it('lists only active assigned houses for non-admins', function () {
    $a = House::factory()->create(['name' => 'A', 'is_active' => true]);
    $b = House::factory()->create(['name' => 'B', 'is_active' => false]);
    House::factory()->create(['name' => 'C', 'is_active' => true]);
    $user = User::factory()->create();
    $user->houses()->attach([$a->id, $b->id]);

    $ids = app(AccessibleHouses::class)->forUser($user)->pluck('id')->all();

    expect($ids)->toBe([$a->id]);
});

it('checks canAccess for non-admins', function () {
    $a = House::factory()->create(['is_active' => true]);
    $b = House::factory()->create(['is_active' => false]);
    $c = House::factory()->create(['is_active' => true]);
    $user = User::factory()->create();
    $user->houses()->attach([$a->id, $b->id]);
    $action = app(AccessibleHouses::class);

    expect($action->canAccess($user, $a))->toBeTrue()
        ->and($action->canAccess($user, $b->id))->toBeFalse()
        ->and($action->canAccess($user, $c))->toBeFalse()
        ->and($action->canAccess($user, 999999))->toBeFalse();
});

it('gives admins all active houses sorted by name without assignment', function () {
    $z = House::factory()->create(['name' => 'Zeta', 'is_active' => true]);
    $a = House::factory()->create(['name' => 'Alpha', 'is_active' => true]);
    $off = House::factory()->create(['name' => 'Off', 'is_active' => false]);
    $admin = User::factory()->admin()->create();
    $action = app(AccessibleHouses::class);

    expect($action->forUser($admin)->pluck('id')->all())->toBe([$a->id, $z->id])
        ->and($action->canAccess($admin, $z))->toBeTrue()
        ->and($action->canAccess($admin, $off))->toBeFalse();
});
