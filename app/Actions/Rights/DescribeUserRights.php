<?php

namespace App\Actions\Rights;

use App\Models\User;
use App\Support\Rights\EffectivePermissions;

/** Rechtestand eines Benutzers im Haus aus Sicht des Akteurs, gemeinsam für API und MCP. */
final class DescribeUserRights
{
    public function __construct(
        private readonly DelegationRules $rules,
        private readonly EffectivePermissions $permissions,
    ) {}

    /**
     * Die Sichtbarkeit des Ziels prüft der Aufrufer vorher über `HouseUsers::find`.
     *
     * @return array<string, mixed>
     */
    public function handle(User $actor, User $target, int $houseId): array
    {
        return [
            'user_id' => $target->id,
            'role_ids' => $this->permissions->roleIds($target, $houseId),
            'permissions' => $this->permissions->explain($target, $houseId),
            'assignable_role_ids' => $this->rules->assignableRoleIds($actor, $target, $houseId),
            'rights_blocker' => $this->rules->rightsBlocker($actor, $target, $houseId),
        ];
    }
}
