<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class CreateUser
{
    /** @param array<string, mixed> $data */
    public function handle(User $actor, array $data): User
    {
        // Benutzer anlegen ist Admin-only (D-04).
        if (! $actor->is_active || ! $actor->is_admin) {
            throw new AuthorizationException;
        }

        $data = array_merge([
            'is_active' => true,
            'locale' => 'de',
            'houses' => [],
        ], array_filter($data, fn ($v) => $v !== null));

        $validated = Validator::make($data, UserRules::forCreate(), UserRules::messages())->validate();

        $roles = collect($validated['roles'] ?? [])->unique()->sort()->values()->all();
        $houses = collect($validated['houses'] ?? [])->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();

        $admin = (bool) ($validated['is_admin'] ?? false);
        $validated = Arr::except($validated, 'is_admin');

        return DB::transaction(function () use ($actor, $validated, $roles, $houses, $admin) {
            $user = User::create(collect($validated)->only(['first_name', 'name', 'email', 'password', 'is_active', 'locale'])->all());

            $user->syncRoles($roles);
            $user->houses()->sync($houses);

            if ($admin) {
                app(SetUserAdminFlag::class)->handle($actor, $user, true);
            }

            if ($roles !== []) {
                $user->recordAudit('roles_synced', [], $roles);
            }
            if ($houses !== []) {
                $user->recordAudit('houses_synced', [], $houses);
            }

            return $user;
        });
    }
}
