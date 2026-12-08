<?php

use App\Models\House;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function runLegacyMigration(): void
{
    (require database_path('migrations/2026_12_07_100004_migrate_legacy_roles_to_houses.php'))->up();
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
        ->where('role_id', $roles[$name])->orderBy('permission')->pluck('permission')->all();

    expect($roles->keys()->all())->toBe(['Buchhaltung', 'Housekeeping', 'Rezeption'])
        ->and($keys('Rezeption'))->toBe(['masterdata.view', 'units.block', 'users.view'])
        ->and($keys('Buchhaltung'))->toBe(['audit.view', 'masterdata.manage', 'masterdata.view'])
        ->and($keys('Housekeeping'))->toBe(['masterdata.view', 'units.block'])
        ->and(DB::table('access_role_grants')->count())->toBe(0);
});

it('changes nothing on a second run', function () {
    $user = User::factory()->create();
    $user->houses()->attach(House::factory()->create()->id);

    runLegacyMigration();
    $before = rightsSnapshot();
    runLegacyMigration();

    expect(rightsSnapshot())->toBe($before);
});
