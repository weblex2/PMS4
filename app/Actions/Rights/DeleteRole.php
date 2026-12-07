<?php

namespace App\Actions\Rights;

use App\Models\AccessRole;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteRole
{
    private const LISTED_USERS = 10;

    public function handle(User $actor, AccessRole $role): void
    {
        if (! $actor->is_active || ! $actor->is_admin) {
            throw new AuthorizationException;
        }

        DB::transaction(function () use ($role) {
            // Die Sperre hält neue Zuweisungen (Fremdschlüssel) bis zum Löschen auf.
            $locked = AccessRole::query()->lockForUpdate()->findOrFail($role->id);

            $this->assertUnassigned($locked);

            // Die DB räumt per Cascade auf; vorher für das Audit-Log leeren (auch als Zielrolle anderer).
            $sources = DB::table('access_role_grants')
                ->where('target_role_id', $locked->id)
                ->where('role_id', '!=', $locked->id)
                ->get(['role_id', 'kind']);
            foreach ($sources as $grant) {
                $source = AccessRole::query()->findOrFail($grant->role_id);
                RoleRules::syncGrants($source, $grant->kind, array_diff($source->grantTargetIds($grant->kind), [$locked->id]));
            }
            RoleRules::syncPermissions($locked, []);
            RoleRules::syncGrants($locked, 'rights', []);
            RoleRules::syncGrants($locked, 'assign', []);

            $locked->delete();
        });
    }

    /** Zugewiesene Rollen bleiben, in welchem Haus auch immer (D-11). */
    private function assertUnassigned(AccessRole $role): void
    {
        $assignments = DB::table('user_house_roles')
            ->join('users', 'users.id', '=', 'user_house_roles.user_id')
            ->join('houses', 'houses.id', '=', 'user_house_roles.house_id')
            ->where('user_house_roles.role_id', $role->id)
            ->orderBy('users.name')->orderBy('users.first_name')->orderBy('houses.name')
            ->get(['users.first_name', 'users.name', 'houses.name as house']);

        if ($assignments->isEmpty()) {
            return;
        }

        $users = $assignments->take(self::LISTED_USERS)
            ->map(fn ($row) => trim("{$row->first_name} {$row->name}")." ({$row->house})")
            ->implode(', ');
        $rest = $assignments->count() - self::LISTED_USERS;
        if ($rest > 0) {
            $users .= ' '.__('pms.role.notifications.in_use.more', ['count' => $rest]);
        }

        throw ValidationException::withMessages([
            'role' => __('pms.role.notifications.in_use.body', ['name' => $role->name, 'users' => $users]),
        ]);
    }
}
