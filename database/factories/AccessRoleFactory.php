<?php

namespace Database\Factories;

use App\Models\AccessRole;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;

/**
 * @extends Factory<AccessRole>
 */
class AccessRoleFactory extends Factory
{
    protected $model = AccessRole::class;

    public function definition(): array
    {
        return ['name' => 'Rolle '.fake()->unique()->numerify('######')];
    }

    /** @param  list<string>  $keys */
    public function withPermissions(array $keys): static
    {
        return $this->afterCreating(function (AccessRole $role) use ($keys) {
            DB::table('access_role_permissions')->insert(
                array_map(fn (string $key) => ['role_id' => $role->id, 'permission' => $key], $keys),
            );
        });
    }
}
