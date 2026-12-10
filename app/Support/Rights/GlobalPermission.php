<?php

namespace App\Support\Rights;

use App\Actions\Houses\AccessibleHouses;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/** Installationsweite Rechte (D-03): Admin oder das Recht in irgendeinem aktiven Haus. */
final class GlobalPermission
{
    public static function can(User $user, string $permission): bool
    {
        PermissionCatalog::assertKnown($permission);

        if (! $user->is_active) {
            return false;
        }

        if ($user->is_admin) {
            return true;
        }

        $rights = app(EffectivePermissions::class);

        // Persönliche Ausnahmen wirken je Haus mit; ein Haus mit Recht genügt.
        foreach (app(AccessibleHouses::class)->forUser($user) as $house) {
            if ($rights->can($user, $house->id, $permission)) {
                return true;
            }
        }

        return false;
    }

    public static function authorize(User $user, string $permission): void
    {
        if (! self::can($user, $permission)) {
            throw new AuthorizationException;
        }
    }
}
