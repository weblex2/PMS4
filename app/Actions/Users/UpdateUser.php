<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class UpdateUser
{
    /** @param array<string, mixed> $data */
    public function handle(User $actor, User $user, array $data): User
    {
        if (! $actor->is_active || ! $actor->is_admin) {
            throw new AuthorizationException;
        }

        $validated = Validator::make($data, UserRules::forUpdate($user))->validate();

        // `boolean` lässt auch 0 und "0" durch: casten, sonst greift der Selbstschutz nicht.
        if (array_key_exists('is_active', $validated)) {
            $validated['is_active'] = (bool) $validated['is_active'];
        }

        // null = nicht übergeben, dann bleibt der Wert unverändert.
        $admin = array_key_exists('is_admin', $validated) ? (bool) $validated['is_admin'] : null;
        $validated = Arr::except($validated, 'is_admin');

        // Selbstschutz (D-R8): sonst sperrt sich der einzige Admin aus.
        if ($actor->is($user) && array_key_exists('is_active', $validated) && $validated['is_active'] === false) {
            throw ValidationException::withMessages(['is_active' => __('pms.user.helpers.self_deactivate')]);
        }

        if (($validated['password'] ?? '') === '') {
            unset($validated['password']);
        }

        $deactivates = ! ($validated['is_active'] ?? true);

        return DB::transaction(function () use ($actor, $user, $validated, $admin, $deactivates) {
            // Muss vor dem ersten Schreiben stehen (Sperrreihenfolge, siehe AdminGuard).
            // Den eigenen Entzug lehnt SetUserAdminFlag mit der passenden Meldung ab.
            if ($user->is_admin && ($deactivates || ($admin === false && ! $actor->is($user)))) {
                AdminGuard::assertNotLastActiveAdmin($user);
            }

            $user->fill(collect($validated)->only(['first_name', 'name', 'email', 'password', 'is_active', 'locale'])->all())->save();

            if ($admin !== null && $admin !== $user->is_admin) {
                app(SetUserAdminFlag::class)->handle($actor, $user, $admin);
            }

            if (array_key_exists('houses', $validated)) {
                $houses = collect($validated['houses'])->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
                $oldHouses = $user->houses()->pluck('houses.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
                if ($oldHouses !== $houses) {
                    // Der Fremdschlüssel löscht die Rechte mit; vorher für das Audit-Log festhalten.
                    foreach (self::rightsInHouses($user, array_diff($oldHouses, $houses), lock: true) as $rights) {
                        $user->recordAudit('rights_removed', $rights, null);
                    }
                    $user->houses()->sync($houses);
                    $user->recordAudit('houses_synced', $oldHouses, $houses);
                }
            }

            return $user;
        });
    }

    /**
     * Rollen und Ausnahmen je Haus; Häuser ohne beides fehlen.
     *
     * @param  array<int>  $houseIds
     * @return list<array{house_id: int, role_ids: list<int>, permissions: array<string, string>}>
     */
    public static function rightsInHouses(User $user, array $houseIds, bool $lock = false): array
    {
        $result = [];
        foreach ($houseIds as $houseId) {
            $where = ['user_id' => $user->id, 'house_id' => $houseId];
            $roleIds = DB::table('user_house_roles')->where($where)->orderBy('role_id')
                ->when($lock, fn ($query) => $query->lockForUpdate())
                ->pluck('role_id')->all();
            $permissions = DB::table('user_house_permissions')->where($where)->orderBy('permission')
                ->when($lock, fn ($query) => $query->lockForUpdate())
                ->pluck('effect', 'permission')->all();

            if ($roleIds !== [] || $permissions !== []) {
                $result[] = ['house_id' => (int) $houseId, 'role_ids' => $roleIds, 'permissions' => $permissions];
            }
        }

        return $result;
    }
}
