<?php

namespace App\Actions\Rights;

use App\Models\AccessRole;
use App\Models\User;
use App\Support\Rights\PermissionCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Eine Zelle der Rechte-Matrix; idempotent. */
final class SetRolePermission
{
    public function handle(User $actor, AccessRole $role, string $permission, bool $granted): void
    {
        if (! $actor->is_active || ! $actor->is_admin) {
            throw new AuthorizationException;
        }

        Validator::make(
            ['permission' => $permission],
            ['permission' => [Rule::in(PermissionCatalog::keys())]],
        )->validate();

        DB::transaction(function () use ($role, $permission, $granted) {
            AccessRole::query()->lockForUpdate()->findOrFail($role->id);

            $keys = $role->permissionKeys();
            RoleRules::syncPermissions($role, $granted
                ? [...$keys, $permission]
                : array_diff($keys, [$permission]));
        });
    }
}
