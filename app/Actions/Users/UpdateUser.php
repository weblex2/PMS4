<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class UpdateUser
{
    /** @param array<string, mixed> $data */
    public function handle(User $actor, User $user, array $data): User
    {
        $validated = Validator::make($data, UserRules::forUpdate($user), UserRules::messages())->validate();

        $roles = collect($validated['roles'])->unique()->sort()->values()->all();

        // Selbstschutz (D-R8): sonst sperrt sich der einzige Admin aus.
        if ($actor->is($user)) {
            if (array_key_exists('is_active', $validated) && $validated['is_active'] === false) {
                throw ValidationException::withMessages(['is_active' => __('pms.user.helpers.self_deactivate')]);
            }
            if ($user->hasRole(Role::Admin->value) && ! in_array(Role::Admin->value, $roles, true)) {
                throw ValidationException::withMessages(['roles' => __('pms.user.helpers.self_admin')]);
            }
        }

        if (($validated['password'] ?? '') === '') {
            unset($validated['password']);
        }

        $admin = in_array(Role::Admin->value, $roles, true);
        $deactivates = ! ($validated['is_active'] ?? true);

        return DB::transaction(function () use ($actor, $user, $validated, $roles, $admin, $deactivates) {
            // Muss vor dem ersten Schreiben stehen (Sperrreihenfolge, siehe AdminGuard).
            if ($user->is_admin && ($deactivates || ! $admin)) {
                AdminGuard::assertNotLastActiveAdmin($user);
            }

            $user->fill(collect($validated)->only(['first_name', 'name', 'email', 'password', 'is_active', 'locale'])->all())->save();

            $oldRoles = $user->getRoleNames()->sort()->values()->all();
            if ($oldRoles !== $roles) {
                $user->syncRoles($roles);
                $user->recordAudit('roles_synced', $oldRoles, $roles);
            }

            if ($admin !== $user->is_admin) {
                app(SetUserAdminFlag::class)->handle($actor, $user, $admin);
            }

            if (array_key_exists('houses', $validated)) {
                $houses = collect($validated['houses'])->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
                $oldHouses = $user->houses()->pluck('houses.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
                if ($oldHouses !== $houses) {
                    $user->houses()->sync($houses);
                    $user->recordAudit('houses_synced', $oldHouses, $houses);
                }
            }

            return $user;
        });
    }
}
