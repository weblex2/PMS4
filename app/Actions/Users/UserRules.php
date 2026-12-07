<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Validation\Rule;

final class UserRules
{
    /** @return array<string, mixed> */
    public static function forCreate(): array
    {
        return array_merge(self::common(), [
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
    }

    /** @return array<string, mixed> */
    public static function forUpdate(User $user): array
    {
        return array_merge(self::common(), [
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);
    }

    /** Fehlermeldung bei leerer Rollenliste (required greift vor min). */
    /** @return array<string, string> */
    public static function messages(): array
    {
        return ['roles.required' => __('validation.custom.roles.min')];
    }

    /** @return array<string, mixed> */
    private static function common(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['boolean'],
            'locale' => ['required', 'in:de,en'],
            'is_admin' => ['boolean'],
            'roles' => ['sometimes', 'array'],
            'roles.*' => [Rule::enum(Role::class)],
            'houses' => ['array'],
            'houses.*' => ['integer', 'exists:houses,id'],
        ];
    }
}
