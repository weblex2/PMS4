<?php

namespace App\Support\Rights;

use App\Actions\Houses\AccessibleHouses;
use App\Models\House;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Einziger Resolver für Rechte je Haus. Liest bei jedem Aufruf die DB, damit Änderungen sofort wirken. */
final class EffectivePermissions
{
    public function __construct(private readonly AccessibleHouses $houses) {}

    public function can(User $user, int $houseId, string $permission): bool
    {
        PermissionCatalog::assertKnown($permission);

        // Haus selbst prüfen: gilt auch für Admins, unabhängig davon, wie AccessibleHouses sie erkennt.
        if (! $user->is_active || ! House::query()->whereKey($houseId)->where('is_active', true)->exists()) {
            return false;
        }

        if ($user->is_admin) {
            return true;
        }

        if (! $this->houses->canAccess($user, $houseId)) {
            return false;
        }

        // Eine persönliche Ausnahme (deny oder allow) geht den Rollen vor.
        $effect = $this->exceptions($user, $houseId)[$permission] ?? null;

        if ($effect !== null) {
            return $effect === 'allow';
        }

        return DB::table('access_role_permissions')
            ->whereIn('role_id', $this->roleIds($user, $houseId))
            ->where('permission', $permission)
            ->exists();
    }

    /** @param  list<string>  $permissions */
    public function canAny(User $user, int $houseId, array $permissions): bool
    {
        // Erst alle Schlüssel prüfen, sonst bliebe ein Tippfehler hinter einem Treffer unentdeckt.
        array_map(PermissionCatalog::assertKnown(...), $permissions);

        foreach ($permissions as $permission) {
            if ($this->can($user, $houseId, $permission)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<int> */
    public function roleIds(User $user, int $houseId): array
    {
        return DB::table('user_house_roles')
            ->where('user_id', $user->id)
            ->where('house_id', $houseId)
            ->orderBy('role_id')
            ->pluck('role_id')
            ->all();
    }

    /** @return array<string, array{effect: 'allow'|'deny'|null, roles: list<string>, allowed: bool}> */
    public function explain(User $user, int $houseId): array
    {
        $exceptions = $this->exceptions($user, $houseId);
        $roles = DB::table('access_role_permissions as p')
            ->join('access_roles as r', 'r.id', '=', 'p.role_id')
            ->whereIn('r.id', $this->roleIds($user, $houseId))
            ->orderBy('r.name')
            ->get(['p.permission', 'r.name'])
            ->groupBy('permission');

        $result = [];
        foreach (PermissionCatalog::keys() as $key) {
            $result[$key] = [
                'effect' => $exceptions[$key] ?? null,
                'roles' => $roles->get($key)?->pluck('name')->all() ?? [],
                'allowed' => $this->can($user, $houseId, $key),
            ];
        }

        return $result;
    }

    /** @return array<string, string> Schlüssel => allow|deny */
    private function exceptions(User $user, int $houseId): array
    {
        return DB::table('user_house_permissions')
            ->where('user_id', $user->id)
            ->where('house_id', $houseId)
            ->pluck('effect', 'permission')
            ->all();
    }
}
