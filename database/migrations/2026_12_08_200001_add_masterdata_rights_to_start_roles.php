<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Datenmigration (D-19), bewusst ohne Klassen aus app/. Fehlende Rollen werden übersprungen. */
return new class extends Migration
{
    private const RIGHTS = [
        'Rezeption' => ['masterdata.view', 'units.block'],
        'Housekeeping' => ['masterdata.view', 'units.block'],
        'Buchhaltung' => ['masterdata.view', 'masterdata.manage'],
    ];

    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::RIGHTS as $name => $permissions) {
                $id = DB::table('access_roles')->where('name', $name)->value('id');

                if ($id === null) {
                    continue;
                }

                foreach ($permissions as $permission) {
                    DB::table('access_role_permissions')->insertOrIgnore(['role_id' => $id, 'permission' => $permission]);
                }
            }
        });
    }

    public function down(): void
    {
        // Bewusst leer: Diese Rechte lassen sich nicht von später vergebenen unterscheiden.
    }
};
