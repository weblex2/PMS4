<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class CreateUser
{
    /** @param array<string, mixed> $data */
    public function handle(array $data): User
    {
        $data = array_merge([
            'is_active' => true,
            'locale' => 'de',
            'houses' => [],
        ], array_filter($data, fn ($v) => $v !== null));

        $validated = Validator::make($data, UserRules::forCreate(), UserRules::messages())->validate();

        $roles = collect($validated['roles'])->unique()->sort()->values()->all();
        $houses = collect($validated['houses'] ?? [])->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();

        return DB::transaction(function () use ($validated, $roles, $houses) {
            $user = User::create(collect($validated)->only(['first_name', 'name', 'email', 'password', 'is_active', 'locale'])->all());

            $user->syncRoles($roles);
            $user->houses()->sync($houses);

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
