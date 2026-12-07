<?php

use App\Models\AccessRole;
use App\Models\House;
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Support\Facades\DB;

it('creates new users without admin flag', function () {
    expect((new User)->is_admin)->toBeFalse()
        ->and(User::factory()->create()->is_admin)->toBeFalse();
});

it('never makes an admin through mass assignment', function () {
    expect((new User)->isFillable('is_admin'))->toBeFalse();

    try {
        User::create([
            'first_name' => 'Eva', 'name' => 'Test', 'email' => 'eva@example.test',
            'password' => 'secret-password', 'is_admin' => true,
        ]);
    } catch (MassAssignmentException) {
        // Ablehnen ist ebenso in Ordnung wie Verwerfen.
    }

    expect(DB::table('users')->where('is_admin', true)->count())->toBe(0);
});

it('casts the admin flag to boolean', function () {
    $user = User::factory()->create();
    DB::table('users')->where('id', $user->id)->update(['is_admin' => 1]);

    expect($user->fresh()->is_admin)->toBeTrue();
});

it('returns only the roles of the requested house', function () {
    [$first, $second] = House::factory()->count(2)->create();
    $here = AccessRole::factory()->create();
    $there = AccessRole::factory()->create();
    $user = User::factory()->withRoleIn($first, $here)->withRoleIn($second, $there)->create();

    expect($user->rolesInHouse($first->id)->pluck('access_roles.id')->all())->toBe([$here->id])
        ->and($user->rolesInHouse($second->id)->pluck('access_roles.id')->all())->toBe([$there->id])
        ->and($user->houses()->count())->toBe(2);
});

it('lists permission keys and grant targets of a role', function () {
    $role = AccessRole::factory()->withPermissions(['users.view', 'audit.view'])->create();
    [$rights, $assign] = AccessRole::factory()->count(2)->create();
    DB::table('access_role_grants')->insert([
        ['role_id' => $role->id, 'target_role_id' => $rights->id, 'kind' => 'rights'],
        ['role_id' => $role->id, 'target_role_id' => $assign->id, 'kind' => 'assign'],
    ]);

    expect($role->permissionKeys())->toEqualCanonicalizing(['users.view', 'audit.view'])
        ->and($role->grantTargetIds('rights'))->toBe([$rights->id])
        ->and($role->grantTargetIds('assign'))->toBe([$assign->id]);
});

it('audits role creation', function () {
    $role = AccessRole::factory()->create(['name' => 'Nachtdienst']);

    expect(DB::table('audits')->where('auditable_type', $role->getMorphClass())
        ->where('auditable_id', $role->id)->where('event', 'created')->count())->toBe(1);
});
