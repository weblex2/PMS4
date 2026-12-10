<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Support\I18n\Languages;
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

    /** @return array<string, mixed> */
    private static function common(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['boolean'],
            'locale' => ['required', Rule::in(Languages::activeCodes())],
            'is_admin' => ['boolean'],
            'houses' => ['array'],
            'houses.*' => ['integer', 'exists:houses,id'],
        ];
    }
}
