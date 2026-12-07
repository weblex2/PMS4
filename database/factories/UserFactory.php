<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\AccessRole;
use App\Models\House;
use App\Models\User;
use Spatie\Permission\Models\Role as RoleModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'is_active' => true,
            'locale' => 'de',
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    public function withRole(Role $role): static
    {
        return $this->afterCreating(function (User $user) use ($role) {
            RoleModel::findOrCreate($role->value, 'web');
            $user->assignRole($role->value);

            // Übergang bis Plan 05: Spatie-Rolle admin und is_admin bleiben gleich.
            if ($role === Role::Admin) {
                $user->forceFill(['is_admin' => true])->saveQuietly();
            }
        });
    }

    public function withRoleIn(House $house, AccessRole $role): static
    {
        return $this->afterCreating(function (User $user) use ($house, $role) {
            $user->houses()->syncWithoutDetaching([$house->id]);
            $user->rolesInHouse($house->id)->attach($role->id);
        });
    }

    public function admin(): static
    {
        return $this->withRole(Role::Admin);
    }
}
