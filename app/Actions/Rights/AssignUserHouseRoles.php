<?php

namespace App\Actions\Rights;

use App\Models\User;
use App\Support\Rights\EffectivePermissions;
use Illuminate\Support\Facades\DB;

/**
 * Setzt die Auswahl der Rollen im Haus für Oberfläche, REST und MCP: vorhandene Rollen,
 * die der Akteur nicht vergeben darf, bleiben erhalten.
 */
final class AssignUserHouseRoles
{
    public function __construct(
        private readonly DelegationRules $rules,
        private readonly EffectivePermissions $permissions,
        private readonly SyncUserHouseRoles $sync,
    ) {}

    /** @param  array<int|string>  $roleIds  Auswahl unter den zuweisbaren Rollen */
    public function handle(User $actor, User $target, int $houseId, array $roleIds): void
    {
        DB::transaction(function () use ($actor, $target, $houseId, $roleIds) {
            [$actor, $target] = $this->rules->lock($actor, $target);

            $keep = array_diff(
                $this->permissions->roleIds($target, $houseId),
                $this->rules->assignableRoleIds($actor, $target, $houseId),
            );

            $this->sync->handle($actor, $target, $houseId, [...array_values($roleIds), ...$keep]);
        });
    }
}
