<?php

use App\Models\AccessRole;
use Illuminate\Support\Facades\DB;

function runStartRoleMigration(): void
{
    (require database_path('migrations/2026_12_08_200001_add_masterdata_rights_to_start_roles.php'))->up();
}

it('gives each start role exactly its rights', function (string $role, array $expected) {
    expect(startRole($role)->permissionKeys())->toEqualCanonicalizing($expected);
})->with([
    ['Rezeption', ['users.view', 'masterdata.view', 'units.block']],
    ['Housekeeping', ['masterdata.view', 'units.block']],
    ['Buchhaltung', ['audit.view', 'masterdata.view', 'masterdata.manage']],
]);

it('adds nothing twice when run again', function () {
    runStartRoleMigration();

    expect(startRole('Rezeption')->permissionKeys())->toHaveCount(3);
});

it('skips a renamed role without recreating it', function () {
    $role = startRole('Housekeeping');
    $role->update(['name' => 'Zimmerdienst']);
    DB::table('access_role_permissions')->where('role_id', $role->id)->delete();

    runStartRoleMigration();

    expect($role->permissionKeys())->toBe([])
        ->and(AccessRole::query()->where('name', 'Housekeeping')->exists())->toBeFalse();
});
