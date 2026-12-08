<?php

namespace App\Actions\Numbering;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/** Nummernkreise pflegen nur aktive Admins (D-18). */
final class NumberingGate
{
    public static function authorize(User $actor): void
    {
        if (! $actor->is_active || ! $actor->is_admin) {
            throw new AuthorizationException;
        }
    }
}
