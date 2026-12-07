<?php

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Spatie\Permission\Models\Role as RoleModel;

it('seeds exactly the three roles', function () {
    $this->seed(RoleSeeder::class);

    expect(RoleModel::pluck('name')->sort()->values()->all())
        ->toBe(['accounting', 'housekeeping', 'reception']);
});

it('is idempotent', function () {
    $this->seed(RoleSeeder::class);
    $this->seed(RoleSeeder::class);

    expect(RoleModel::count())->toBe(3);
});

it('assigns a role to a user', function () {
    $this->seed(RoleSeeder::class);
    $user = User::factory()->create();

    $user->assignRole(Role::Reception->value);

    expect($user->fresh()->hasRole('reception'))->toBeTrue()
        ->and($user->fresh()->hasRole('admin'))->toBeFalse();
});

it('provides german labels', function () {
    expect(Role::Reception->label())->toBe('Rezeption')
        ->and(Role::Housekeeping->label())->toBe('Housekeeping')
        ->and(Role::Accounting->label())->toBe('Buchhaltung');
});
