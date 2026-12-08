<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

/** Benutzerliste mit Stammdaten, Admin-only (D-04). */
final class UserDirectory
{
    public function query(User $actor): Builder
    {
        if (! $actor->is_active || ! $actor->is_admin) {
            throw new AuthorizationException;
        }

        return User::query();
    }

    public function find(User $actor, int $id): User
    {
        return $this->query($actor)->findOrFail($id);
    }
}
