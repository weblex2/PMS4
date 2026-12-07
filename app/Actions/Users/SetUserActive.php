<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/** Aktivieren/Deaktivieren statt Löschen (Audit-Spur). */
final class SetUserActive
{
    public function handle(User $actor, User $user, bool $active): User
    {
        if (! $active && $actor->is($user)) {
            throw ValidationException::withMessages(['is_active' => __('pms.user.helpers.self_deactivate')]);
        }

        $user->is_active = $active;
        $user->save();

        return $user;
    }
}
