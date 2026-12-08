<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Aktivieren/Deaktivieren statt Löschen (Audit-Spur). */
final class SetUserActive
{
    public function handle(User $actor, User $user, bool $active): User
    {
        if (! $actor->is_active || ! $actor->is_admin) {
            throw new AuthorizationException;
        }

        if (! $active && $actor->is($user)) {
            throw ValidationException::withMessages(['is_active' => __('pms.user.helpers.self_deactivate')]);
        }

        return DB::transaction(function () use ($user, $active) {
            if (! $active && $user->is_admin) {
                AdminGuard::assertNotLastActiveAdmin($user);
            }

            $user->is_active = $active;
            $user->save();

            return $user;
        });
    }
}
