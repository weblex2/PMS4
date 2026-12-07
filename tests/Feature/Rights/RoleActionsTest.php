<?php

use App\Actions\Rights\CreateRole;
use App\Actions\Rights\DeleteRole;
use App\Actions\Rights\SetRolePermission;
use App\Actions\Rights\UpdateRole;
use App\Models\AccessRole;
use App\Models\Audit;
use App\Models\House;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
});

/** Erste Meldung je Feld der erwarteten ValidationException. */
function roleErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return array_map(fn (array $messages) => $messages[0], $e->errors());
    }

    throw new RuntimeException('Keine ValidationException');
}

/** @return list<string> */
function roleEvents(AccessRole $role): array
{
    return Audit::query()
        ->where('auditable_type', $role->getMorphClass())
        ->where('auditable_id', $role->id)
        ->orderBy('id')
        ->pluck('event')
        ->all();
}

function lastRoleAudit(AccessRole $role, string $event): Audit
{
    return Audit::query()
        ->where('auditable_type', $role->getMorphClass())
        ->where('auditable_id', $role->id)
        ->where('event', $event)
        ->latest('id')
        ->firstOrFail();
}

it('refuses non-admins and inactive admins in all four actions', function (Closure $actor) {
    $actor = $actor();
    $role = AccessRole::factory()->create(['name' => 'Frei']);

    foreach ([
        fn () => app(CreateRole::class)->handle($actor, ['name' => 'Neu']),
        fn () => app(UpdateRole::class)->handle($actor, $role, ['name' => 'Anders']),
        fn () => app(SetRolePermission::class)->handle($actor, $role, 'audit.view', true),
        fn () => app(DeleteRole::class)->handle($actor, $role),
    ] as $call) {
        expect($call)->toThrow(AuthorizationException::class);
    }

    expect($role->fresh()->name)->toBe('Frei')
        ->and($role->permissionKeys())->toBe([])
        ->and(AccessRole::query()->where('name', 'Neu')->exists())->toBeFalse();
})->with([
    'non-admin' => [fn () => User::factory()->create()],
    'inactive admin' => [fn () => User::factory()->admin()->inactive()->create()],
]);

it('trims the name and requires it with at most 50 characters', function () {
    $role = app(CreateRole::class)->handle($this->admin, ['name' => '  Teamleitung  ']);

    expect($role->name)->toBe('Teamleitung')
        ->and(roleErrors(fn () => app(CreateRole::class)->handle($this->admin, ['name' => '   '])))->toHaveKey('name')
        ->and(roleErrors(fn () => app(CreateRole::class)->handle($this->admin, [])))->toHaveKey('name')
        ->and(roleErrors(fn () => app(CreateRole::class)->handle($this->admin, ['name' => str_repeat('a', 51)])))
        ->toBe(['name' => 'Der Name der Rolle darf höchstens 50 Zeichen lang sein.']);
});

it('rejects a name that differs only in case, also on rename', function () {
    $taken = ['name' => 'Eine Rolle mit diesem Namen gibt es bereits.'];
    $other = AccessRole::factory()->create();

    expect(roleErrors(fn () => app(CreateRole::class)->handle($this->admin, ['name' => 'rezeption'])))->toBe($taken)
        ->and(roleErrors(fn () => app(UpdateRole::class)->handle($this->admin, $other, ['name' => ' REZEPTION '])))->toBe($taken);
});

it('renames every template including start roles', function () {
    $role = startRole('Rezeption');

    app(UpdateRole::class)->handle($this->admin, $role, ['name' => 'rezeption']);

    expect($role->fresh()->name)->toBe('rezeption')
        ->and(lastRoleAudit($role, 'updated')->new_values)->toBe(['name' => 'rezeption'])
        ->and(lastRoleAudit($role, 'updated')->user_id)->toBe($this->admin->id);
});

it('copies rights but no target roles', function () {
    $target = AccessRole::factory()->create();
    $source = app(CreateRole::class)->handle($this->admin, [
        'name' => 'Quelle',
        'permissions' => ['users.view', 'audit.view'],
        'grants_rights' => [$target->id],
        'grants_assign' => [$target->id],
    ]);

    $copy = app(CreateRole::class)->handle($this->admin, ['name' => 'Kopie', 'copy_from' => $source->id]);

    expect($copy->permissionKeys())->toBe(['audit.view', 'users.view'])
        ->and($copy->grantTargetIds('rights'))->toBe([])
        ->and($copy->grantTargetIds('assign'))->toBe([]);
});

it('lets given permissions win over copy_from', function () {
    $source = AccessRole::factory()->withPermissions(['audit.view'])->create();

    $role = app(CreateRole::class)->handle($this->admin, ['name' => 'Leer', 'copy_from' => $source->id, 'permissions' => []]);

    expect($role->permissionKeys())->toBe([]);
});

it('changes only the keys passed to UpdateRole and allows the role as its own target', function () {
    $role = app(CreateRole::class)->handle($this->admin, ['name' => 'Team', 'permissions' => ['audit.view']]);

    app(UpdateRole::class)->handle($this->admin, $role, ['grants_assign' => [$role->id]]);

    expect($role->fresh()->name)->toBe('Team')
        ->and($role->permissionKeys())->toBe(['audit.view'])
        ->and($role->grantTargetIds('assign'))->toBe([$role->id])
        ->and($role->grantTargetIds('rights'))->toBe([]);

    app(UpdateRole::class)->handle($this->admin, $role, ['permissions' => [], 'grants_assign' => []]);

    expect($role->permissionKeys())->toBe([])->and($role->grantTargetIds('assign'))->toBe([]);
});

it('rejects unknown permission keys and target role ids without writing', function () {
    $role = AccessRole::factory()->create(['name' => 'Fest']);
    $create = fn (array $data) => fn () => app(CreateRole::class)->handle($this->admin, ['name' => 'Neu'] + $data);

    expect(roleErrors($create(['permissions' => ['nope.key']])))->toHaveKey('permissions.0')
        ->and(roleErrors($create(['grants_rights' => [999999]])))->toHaveKey('grants_rights.0')
        ->and(roleErrors($create(['grants_assign' => [999999]])))->toHaveKey('grants_assign.0')
        ->and(roleErrors($create(['copy_from' => 999999])))->toHaveKey('copy_from')
        ->and(roleErrors(fn () => app(UpdateRole::class)->handle($this->admin, $role, ['name' => 'Anders', 'permissions' => ['nope.key']])))
        ->toHaveKey('permissions.0')
        ->and(roleErrors(fn () => app(SetRolePermission::class)->handle($this->admin, $role, 'nope.key', true)))
        ->toHaveKey('permission')
        ->and($role->fresh()->name)->toBe('Fest')
        ->and($role->permissionKeys())->toBe([])
        ->and(AccessRole::query()->where('name', 'Neu')->exists())->toBeFalse();
});

it('sets a single permission idempotently with one audit per change', function () {
    $role = AccessRole::factory()->create();
    $set = fn (bool $granted) => app(SetRolePermission::class)->handle($this->admin, $role, 'audit.view', $granted);

    $set(true);
    $set(true);

    expect($role->permissionKeys())->toBe(['audit.view']);

    $set(false);
    $set(false);

    expect($role->permissionKeys())->toBe([])
        ->and(roleEvents($role))->toBe(['created', 'role_permission_set', 'role_permission_set'])
        ->and(lastRoleAudit($role, 'role_permission_set')->old_values)->toBe(['audit.view'])
        ->and(lastRoleAudit($role, 'role_permission_set')->new_values)->toBe([]);
});

it('audits created roles, permissions and grants with the actor', function () {
    $target = AccessRole::factory()->create();

    $role = app(CreateRole::class)->handle($this->admin, [
        'name' => 'Neu', 'permissions' => ['audit.view'], 'grants_rights' => [$target->id],
    ]);

    expect(roleEvents($role))->toBe(['created', 'role_permission_set', 'role_grant_set'])
        ->and(lastRoleAudit($role, 'role_grant_set')->old_values)->toBe(['rights' => []])
        ->and(lastRoleAudit($role, 'role_grant_set')->new_values)->toBe(['rights' => [$target->id]])
        ->and(Audit::query()->where('auditable_id', $role->id)->where('auditable_type', $role->getMorphClass())
            ->pluck('user_id')->unique()->all())->toBe([$this->admin->id]);

    app(UpdateRole::class)->handle($this->admin, $role, [
        'name' => 'Neu', 'permissions' => ['audit.view'], 'grants_rights' => [$target->id],
    ]);

    expect(roleEvents($role))->toHaveCount(3);
});

it('blocks deleting an assigned role and names users with house', function () {
    $role = AccessRole::factory()->create(['name' => 'Team']);
    $house = House::factory()->create(['name' => 'Alpha']);
    User::factory()->withRoleIn($house, $role)->create(['first_name' => 'Rita', 'name' => 'Muster']);

    expect(roleErrors(fn () => app(DeleteRole::class)->handle($this->admin, $role)))
        ->toBe(['role' => 'Die Rolle „Team“ ist noch zugewiesen: Rita Muster (Alpha). Entfernen Sie die Zuweisungen zuerst.'])
        ->and($role->fresh())->not->toBeNull()
        ->and(roleEvents($role))->toBe(['created']);
});

it('lists at most ten assignments and counts the rest', function () {
    $role = AccessRole::factory()->create(['name' => 'Team']);
    $house = House::factory()->create(['name' => 'Alpha']);
    foreach (range(1, 12) as $i) {
        User::factory()->withRoleIn($house, $role)->create(['first_name' => 'U', 'name' => sprintf('N%02d', $i)]);
    }

    $message = roleErrors(fn () => app(DeleteRole::class)->handle($this->admin, $role))['role'];

    expect($message)->toContain('U N10 (Alpha) und 2 weitere.')
        ->and($message)->not->toContain('N11');
});

it('deletes a free start role with its rights and target roles', function () {
    $role = startRole('Housekeeping');
    $other = AccessRole::factory()->create();
    app(UpdateRole::class)->handle($this->admin, $role, ['permissions' => ['audit.view'], 'grants_rights' => [$other->id]]);
    app(UpdateRole::class)->handle($this->admin, $other, ['grants_assign' => [$role->id]]);
    DB::table('user_house_roles')->where('role_id', $role->id)->delete();

    app(DeleteRole::class)->handle($this->admin, $role);

    expect(AccessRole::query()->find($role->id))->toBeNull()
        ->and(DB::table('access_role_permissions')->where('role_id', $role->id)->count())->toBe(0)
        ->and(DB::table('access_role_grants')->where('role_id', $role->id)->orWhere('target_role_id', $role->id)->count())->toBe(0)
        ->and(lastRoleAudit($role, 'deleted')->user_id)->toBe($this->admin->id)
        ->and(lastRoleAudit($role, 'role_permission_set')->old_values)->toBe(['audit.view'])
        ->and(lastRoleAudit($role, 'role_grant_set')->new_values)->toBe(['rights' => []])
        ->and(lastRoleAudit($other, 'role_grant_set')->old_values)->toBe(['assign' => [$role->id]])
        ->and(lastRoleAudit($other, 'role_grant_set')->new_values)->toBe(['assign' => []]);
});
