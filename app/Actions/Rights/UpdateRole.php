<?php

namespace App\Actions\Rights;

use App\Models\AccessRole;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class UpdateRole
{
    /** @param array<string, mixed> $data nur übergebene Schlüssel werden geändert */
    public function handle(User $actor, AccessRole $role, array $data): AccessRole
    {
        if (! $actor->is_active || ! $actor->is_admin) {
            throw new AuthorizationException;
        }

        $data = RoleRules::trimName($data);
        $rules = Arr::except(RoleRules::rules($role), 'copy_from');
        array_unshift($rules['name'], 'sometimes');
        $validated = Validator::make($data, $rules, RoleRules::messages())->validate();

        return DB::transaction(function () use ($role, $validated) {
            // Sperrt die Vorlage, damit alte und neue Listen im Audit-Log stimmen.
            AccessRole::query()->lockForUpdate()->findOrFail($role->id);

            if (array_key_exists('name', $validated)) {
                $role->fill(['name' => $validated['name']])->save();
            }
            if (array_key_exists('permissions', $validated)) {
                RoleRules::syncPermissions($role, $validated['permissions']);
            }
            foreach (['rights', 'assign'] as $kind) {
                if (array_key_exists("grants_{$kind}", $validated)) {
                    RoleRules::syncGrants($role, $kind, $validated["grants_{$kind}"]);
                }
            }

            return $role;
        });
    }
}
