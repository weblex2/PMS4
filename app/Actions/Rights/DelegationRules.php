<?php

namespace App\Actions\Rights;

use App\Actions\Houses\AccessibleHouses;
use App\Models\House;
use App\Models\User;
use App\Support\Rights\EffectivePermissions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Einzige Wahrheit für Delegation (D-17, D-18, D-R19), für Oberfläche und spätere API. */
final class DelegationRules
{
    private const USER_KEYS = ['users.view', 'users.rights.manage', 'users.roles.assign'];

    public function __construct(
        private readonly AccessibleHouses $houses,
        private readonly EffectivePermissions $permissions,
    ) {}

    /**
     * Sperrt Akteur und Ziel in einer Abfrage (feste Reihenfolge) und liefert die frischen Modelle.
     * Nur innerhalb einer Transaktion und vor jeder anderen Abfrage aufrufen.
     *
     * @return array{0: User, 1: User} Akteur, Ziel
     */
    public function lock(User $actor, User $target): array
    {
        $users = User::query()->whereKey([$actor->id, $target->id])->orderBy('id')->lockForUpdate()->get();

        return [
            $users->find($actor->id) ?? throw new AuthorizationException,
            $users->find($target->id) ?? throw new AuthorizationException,
        ];
    }

    /** @return Collection<int, House> Häuser, in denen der Akteur mit Benutzern zu tun hat (D-19). */
    public function housesFor(User $actor): Collection
    {
        if (! $actor->is_active) {
            return new Collection;
        }

        $houses = $this->houses->forUser($actor);

        return $actor->is_admin
            ? $houses
            : $houses->filter(fn (House $house) => $this->permissions->canAny($actor, $house->id, self::USER_KEYS))->values();
    }

    /** Warum der Akteur die Einzelrechte des Ziels im Haus nicht ändern darf; null = er darf. */
    public function rightsBlocker(User $actor, User $target, int $houseId): ?string
    {
        // can() prüft aktiven Akteur, aktives Haus und Mitgliedschaft; Admins brauchen keine.
        // users.view ist für jede Delegation Pflicht (D-25).
        if (! $this->permissions->can($actor, $houseId, 'users.view')
            || ! $this->permissions->can($actor, $houseId, 'users.rights.manage') || ! $target->hasHouse($houseId)) {
            return 'no_permission';
        }

        if ($target->is_admin) {
            return 'admin';
        }

        if ($actor->is($target)) {
            return 'self';
        }

        // Admins sind nicht an die Zielrollen gebunden.
        if ($actor->is_admin) {
            return null;
        }

        $roles = $this->permissions->roleIds($target, $houseId);

        // Eigener Fall: eine leere Liste wäre sonst Teilmenge jeder Zielliste.
        if ($roles === []) {
            return 'no_roles';
        }

        return array_diff($roles, $this->grantedRoleIds($actor, $houseId, 'rights')) === [] ? null : 'not_manageable';
    }

    /** @return list<int> Rollen, die der Akteur dem Ziel im Haus geben oder nehmen darf (D-18). */
    public function assignableRoleIds(User $actor, User $target, int $houseId): array
    {
        if (! $this->permissions->can($actor, $houseId, 'users.view')
            || ! $this->permissions->can($actor, $houseId, 'users.roles.assign')
            || ! $target->hasHouse($houseId) || $target->is_admin || $actor->is($target)) {
            return [];
        }

        return $actor->is_admin
            ? DB::table('access_roles')->orderBy('id')->pluck('id')->all()
            : $this->grantedRoleIds($actor, $houseId, 'assign');
    }

    /**
     * Vereinigung der Zielrollen aller Rollen des Akteurs in genau diesem Haus.
     *
     * @param  'rights'|'assign'  $kind
     * @return list<int>
     */
    private function grantedRoleIds(User $actor, int $houseId, string $kind): array
    {
        return DB::table('access_role_grants')
            ->whereIn('role_id', $this->permissions->roleIds($actor, $houseId))
            ->where('kind', $kind)
            ->distinct()
            ->orderBy('target_role_id')
            ->pluck('target_role_id')
            ->all();
    }
}
