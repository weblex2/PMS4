<?php

namespace App\Actions\Rights;

use App\Models\AccessRole;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class CreateRole
{
    /** @param array<string, mixed> $data */
    public function handle(User $actor, array $data): AccessRole
    {
        // Rollen-Vorlagen ändert nur ein Admin (D-04).
        if (! $actor->is_active || ! $actor->is_admin) {
            throw new AuthorizationException;
        }

        $data = RoleRules::trimName(array_filter($data, fn ($v) => $v !== null));
        $validated = Validator::make($data, RoleRules::rules(), RoleRules::messages())->validate();

        return DB::transaction(function () use ($validated) {
            $permissions = $validated['permissions'] ?? null;
            // Kopie übernimmt nur die Rechte, keine Zielrollen (D-13).
            if ($permissions === null && isset($validated['copy_from'])) {
                $permissions = AccessRole::query()->findOrFail($validated['copy_from'])->permissionKeys();
            }

            $role = AccessRole::create(['name' => $validated['name']]);

            RoleRules::syncPermissions($role, $permissions ?? []);
            RoleRules::syncGrants($role, 'rights', $validated['grants_rights'] ?? []);
            RoleRules::syncGrants($role, 'assign', $validated['grants_assign'] ?? []);

            return $role;
        });
    }
}
