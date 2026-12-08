<?php

namespace App\Actions\Rights;

use App\Models\AccessRole;
use App\Models\User;
use App\Support\Rights\EffectivePermissions;
use Illuminate\Auth\Access\AuthorizationException;

/** Rollenvorlagen lesen, gemeinsam für API und MCP. */
final class ListRoles
{
    public function __construct(
        private readonly EffectivePermissions $permissions,
        private readonly HouseUsers $users,
        private readonly DelegationRules $rules,
    ) {}

    /**
     * @param  int|null  $userId  mit Ziel zusätzlich `assignable` je Rolle
     * @return list<array{id: int, name: string, permissions: list<string>, assignable?: bool}>
     */
    public function handle(User $actor, int $houseId, ?int $userId = null): array
    {
        if (! $this->permissions->can($actor, $houseId, 'users.view')) {
            throw new AuthorizationException;
        }

        $assignable = $userId === null
            ? null
            : $this->rules->assignableRoleIds($actor, $this->users->find($actor, $houseId, $userId), $houseId);

        return AccessRole::query()->orderBy('name')->orderBy('id')->get()
            ->map(fn (AccessRole $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'permissions' => $role->permissionKeys(),
            ] + ($assignable === null ? [] : ['assignable' => in_array($role->id, $assignable, true)]))
            ->all();
    }
}
