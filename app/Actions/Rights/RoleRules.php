<?php

namespace App\Actions\Rights;

use App\Models\AccessRole;
use App\Support\Rights\PermissionCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Gemeinsame Regeln und Pivot-Schreibwege der Rollen-Vorlagen. */
final class RoleRules
{
    /** @return array<string, mixed> */
    public static function rules(?AccessRole $role = null): array
    {
        return [
            'name' => ['required', 'string', 'max:50', Rule::unique('access_roles', 'name')->ignore($role?->id)],
            'copy_from' => ['nullable', 'integer', 'exists:access_roles,id'],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(PermissionCatalog::keys())],
            'grants_rights' => ['array'],
            'grants_rights.*' => ['integer', 'exists:access_roles,id'],
            'grants_assign' => ['array'],
            'grants_assign.*' => ['integer', 'exists:access_roles,id'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'name.unique' => __('validation.custom.role.name.unique'),
            'name.max' => __('validation.custom.role.name.max'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function trimName(array $data): array
    {
        if (is_string($data['name'] ?? null)) {
            $data['name'] = trim($data['name']);
        }

        return $data;
    }

    /**
     * Ersetzt die Rechte der Rolle. Nur innerhalb einer Transaktion aufrufen.
     *
     * @param  array<string>  $permissions
     */
    public static function syncPermissions(AccessRole $role, array $permissions): void
    {
        $old = $role->permissionKeys();
        $new = collect($permissions)->unique()->sort()->values()->all();
        if ($old === $new) {
            return;
        }

        DB::table('access_role_permissions')->where('role_id', $role->id)
            ->whereIn('permission', array_diff($old, $new))->delete();
        DB::table('access_role_permissions')->insert(array_map(
            fn (string $key) => ['role_id' => $role->id, 'permission' => $key],
            array_values(array_diff($new, $old)),
        ));

        $role->recordAudit('role_permission_set', $old, $new);
    }

    /**
     * Ersetzt die Zielrollen einer Art. Nur innerhalb einer Transaktion aufrufen.
     *
     * @param  'rights'|'assign'  $kind
     * @param  array<int|string>  $targetIds
     */
    public static function syncGrants(AccessRole $role, string $kind, array $targetIds): void
    {
        $old = $role->grantTargetIds($kind);
        $new = collect($targetIds)->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
        if ($old === $new) {
            return;
        }

        DB::table('access_role_grants')->where('role_id', $role->id)->where('kind', $kind)
            ->whereIn('target_role_id', array_diff($old, $new))->delete();
        DB::table('access_role_grants')->insert(array_map(
            fn (int $id) => ['role_id' => $role->id, 'target_role_id' => $id, 'kind' => $kind],
            array_values(array_diff($new, $old)),
        ));

        $role->recordAudit('role_grant_set', [$kind => $old], [$kind => $new]);
    }
}
