<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/** Datenmigration, bewusst ohne Klassen aus app/ und ohne Spatie: Alle Werte stehen fest in der Datei. */
return new class extends Migration
{
    private const USER_TYPE = 'App\\Models\\User';

    /** Startrollen (D-20), ohne Zielrollen. */
    private const START_ROLES = [
        'Rezeption' => ['users.view'],
        'Housekeeping' => [],
        'Buchhaltung' => ['audit.view'],
    ];

    private const LEGACY_ROLES = [
        'reception' => 'Rezeption',
        'housekeeping' => 'Housekeeping',
        'accounting' => 'Buchhaltung',
    ];

    public function up(): void
    {
        DB::transaction(function () {
            $this->createStartRoles();

            if (Schema::hasTable('model_has_roles')) {
                $this->takeOverAssignments();
            }
        });
    }

    public function down(): void
    {
        // Bewusst leer: Übernommene Rechte lassen sich nicht von später vergebenen unterscheiden.
    }

    private function createStartRoles(): void
    {
        if (DB::table('access_roles')->exists()) {
            return;
        }

        foreach (self::START_ROLES as $name => $permissions) {
            $id = DB::table('access_roles')->insertGetId([
                'name' => $name, 'created_at' => now(), 'updated_at' => now(),
            ]);

            foreach ($permissions as $permission) {
                DB::table('access_role_permissions')->insert(['role_id' => $id, 'permission' => $permission]);
            }
        }
    }

    private function takeOverAssignments(): void
    {
        $assignments = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->join('users', 'users.id', '=', 'model_has_roles.model_id')
            ->where('model_has_roles.model_type', self::USER_TYPE)
            ->orderBy('users.id')
            ->get(['users.id as user_id', 'roles.name as role'])
            ->groupBy('user_id');

        $roleIds = DB::table('access_roles')->pluck('id', 'name');

        foreach ($assignments as $userId => $rows) {
            $legacy = $rows->pluck('role')->all();

            // Admins haben alle Rechte und bekommen deshalb keine Hausrollen.
            $taken = in_array('admin', $legacy, true)
                ? $this->makeAdmin($userId)
                : $this->assignHouseRoles($userId, $legacy, $roleIds->all());

            if ($taken !== []) {
                DB::table('audits')->insert([
                    'event' => 'roles_migrated',
                    'auditable_type' => self::USER_TYPE,
                    'auditable_id' => $userId,
                    'old_values' => json_encode(['roles' => $legacy]),
                    'new_values' => json_encode($taken),
                ]);
            }
        }
    }

    /** @return array<string, mixed> Übernommenes, leer wenn nichts geändert wurde. */
    private function makeAdmin(int $userId): array
    {
        $changed = DB::table('users')->where('id', $userId)->where('is_admin', false)->update(['is_admin' => true]);

        return $changed ? ['is_admin' => true] : [];
    }

    /**
     * @param  list<string>  $legacy
     * @param  array<string, int>  $roleIds
     * @return array<string, mixed> Übernommenes, leer wenn nichts geändert wurde.
     */
    private function assignHouseRoles(int $userId, array $legacy, array $roleIds): array
    {
        $names = array_values(array_intersect_key(self::LEGACY_ROLES, array_flip($legacy)));

        if ($names === []) {
            return [];
        }

        $houseIds = DB::table('house_user')->where('user_id', $userId)->orderBy('house_id')->pluck('house_id');

        if ($houseIds->isEmpty()) {
            Log::warning('Rollenübernahme: Benutzer ohne Haus, Rolle nicht übernommen.', [
                'user_id' => $userId, 'roles' => $legacy,
            ]);

            return [];
        }

        $taken = [];

        foreach ($houseIds as $houseId) {
            foreach ($names as $name) {
                if (isset($roleIds[$name]) && DB::table('user_house_roles')->insertOrIgnore([
                    'user_id' => $userId, 'house_id' => $houseId, 'role_id' => $roleIds[$name],
                ])) {
                    $taken[$houseId][] = $name;
                }
            }
        }

        return $taken === [] ? [] : ['house_roles' => $taken];
    }
};
