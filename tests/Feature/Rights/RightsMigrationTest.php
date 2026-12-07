<?php

use App\Models\House;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

function runLegacyMigration(): void
{
    (require database_path('migrations/2026_12_07_100004_migrate_legacy_roles_to_houses.php'))->up();
}

/** Spatie-Altzuweisung ohne Spatie-Klassen. */
function legacyRole(User $user, string $name): void
{
    $roleId = DB::table('roles')->where('name', $name)->value('id')
        ?? DB::table('roles')->insertGetId(['name' => $name, 'guard_name' => 'web']);

    DB::table('model_has_roles')->insert([
        'role_id' => $roleId, 'model_type' => User::class, 'model_id' => $user->id,
    ]);
}

function houseRoleNames(User $user, House $house): array
{
    return DB::table('user_house_roles')
        ->join('access_roles', 'access_roles.id', '=', 'user_house_roles.role_id')
        ->where('user_id', $user->id)->where('house_id', $house->id)
        ->orderBy('name')->pluck('name')->all();
}

function rightsSnapshot(): array
{
    return [
        DB::table('access_roles')->orderBy('id')->get()->toJson(),
        DB::table('access_role_permissions')->orderBy('role_id')->orderBy('permission')->get()->toJson(),
        DB::table('user_house_roles')->orderBy('user_id')->orderBy('house_id')->orderBy('role_id')->get()->toJson(),
        DB::table('users')->orderBy('id')->pluck('is_admin', 'id')->all(),
        DB::table('audits')->where('event', 'roles_migrated')->count(),
    ];
}

it('creates exactly the three start roles with their permissions and no grants', function () {
    $roles = DB::table('access_roles')->orderBy('name')->pluck('id', 'name');
    $keys = fn (string $name) => DB::table('access_role_permissions')
        ->where('role_id', $roles[$name])->pluck('permission')->all();

    expect($roles->keys()->all())->toBe(['Buchhaltung', 'Housekeeping', 'Rezeption'])
        ->and($keys('Rezeption'))->toBe(['users.view'])
        ->and($keys('Buchhaltung'))->toBe(['audit.view'])
        ->and($keys('Housekeeping'))->toBe([])
        ->and(DB::table('access_role_grants')->count())->toBe(0);
});

it('turns a spatie admin into is_admin without house roles', function () {
    $user = User::factory()->create();
    $user->houses()->attach(House::factory()->create()->id);
    legacyRole($user, 'admin');
    legacyRole($user, 'reception');

    runLegacyMigration();

    expect($user->refresh()->is_admin)->toBeTrue()
        ->and(DB::table('user_house_roles')->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table('audits')->where('event', 'roles_migrated')->where('auditable_id', $user->id)->count())->toBe(1);
});

it('copies legacy roles into every house of the user', function (string $legacy, string $name) {
    [$first, $second] = House::factory()->count(2)->create();
    $user = User::factory()->create();
    $user->houses()->attach([$first->id, $second->id]);
    legacyRole($user, $legacy);

    runLegacyMigration();

    expect(houseRoleNames($user, $first))->toBe([$name])
        ->and(houseRoleNames($user, $second))->toBe([$name])
        ->and($user->refresh()->is_admin)->toBeFalse()
        ->and(DB::table('audits')->where('event', 'roles_migrated')->where('auditable_id', $user->id)->count())->toBe(1);
})->with([
    ['reception', 'Rezeption'],
    ['housekeeping', 'Housekeeping'],
    ['accounting', 'Buchhaltung'],
]);

it('skips a non-admin without a house and logs the user id', function () {
    $user = User::factory()->create();
    legacyRole($user, 'reception');
    Log::spy();

    runLegacyMigration();

    expect(DB::table('user_house_roles')->count())->toBe(0)
        ->and(DB::table('audits')->where('event', 'roles_migrated')->count())->toBe(0);
    Log::shouldHaveReceived('warning')->once()
        ->withArgs(fn (string $message, array $context) => $context['user_id'] === $user->id);
});

it('changes nothing on a second run', function () {
    $admin = User::factory()->create();
    legacyRole($admin, 'admin');
    $user = User::factory()->create();
    $user->houses()->attach(House::factory()->create()->id);
    legacyRole($user, 'reception');

    runLegacyMigration();
    $before = rightsSnapshot();
    runLegacyMigration();

    expect(rightsSnapshot())->toBe($before)
        ->and($before[4])->toBe(2);
});
