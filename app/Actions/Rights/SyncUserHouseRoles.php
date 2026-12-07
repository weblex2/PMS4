<?php

namespace App\Actions\Rights;

use App\Models\User;
use App\Support\Rights\EffectivePermissions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** Setzt die Rollen eines Benutzers im Haus; geprüft wird nur die Differenz zum Bestand (D-18). */
final class SyncUserHouseRoles
{
    public function __construct(
        private readonly DelegationRules $rules,
        private readonly EffectivePermissions $permissions,
    ) {}

    /** @param  array<int|string>  $roleIds  vollständiger Soll-Stand, auch nicht zuweisbare vorhandene Rollen */
    public function handle(User $actor, User $target, int $houseId, array $roleIds): void
    {
        DB::transaction(function () use ($actor, $target, $houseId, $roleIds) {
            [$actor, $target] = $this->rules->lock($actor, $target);

            // Wer gar nichts zuweisen darf, wird auch ohne Änderung abgelehnt.
            $assignable = $this->rules->assignableRoleIds($actor, $target, $houseId);
            if ($assignable === []) {
                throw new AuthorizationException;
            }

            // Strikt prüfen: ein Cast würde aus "1abc" die Rolle 1 machen.
            $wanted = collect($roleIds)
                ->map(fn ($id) => filter_var($id, FILTER_VALIDATE_INT) ?: throw new AuthorizationException)
                ->unique()->sort()->values()->all();

            $current = $this->permissions->roleIds($target, $houseId);
            $added = array_values(array_diff($wanted, $current));
            $removed = array_values(array_diff($current, $wanted));

            // Eine unzulässige ID verwirft die gesamte Änderung; unbekannte IDs sind nie zuweisbar.
            if (array_diff([...$added, ...$removed], $assignable) !== []) {
                throw new AuthorizationException;
            }

            if ($removed !== []) {
                $target->rolesInHouse($houseId)->detach($removed);
                $target->recordAudit('role_removed', ['house_id' => $houseId, 'role_ids' => $removed], null);
            }
            if ($added !== []) {
                $target->rolesInHouse($houseId)->attach($added);
                $target->recordAudit('role_assigned', null, ['house_id' => $houseId, 'role_ids' => $added]);
            }
        });
    }
}
