<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Einziger Schreibweg für users.is_admin (D-09, D-24). */
final class SetUserAdminFlag
{
    public function handle(User $actor, User $user, bool $admin): User
    {
        if (! $actor->is_active || ! $actor->is_admin) {
            throw new AuthorizationException;
        }

        if ($actor->is($user)) {
            throw ValidationException::withMessages(['is_admin' => __('pms.user.helpers.self_is_admin')]);
        }

        return DB::transaction(function () use ($user, $admin) {
            if (! $admin) {
                AdminGuard::assertNotLastActiveAdmin($user);
            }

            $user->forceFill(['is_admin' => $admin])->save();

            return $user;
        });
    }
}
