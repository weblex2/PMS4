<?php

namespace App\Support\Rights;

use InvalidArgumentException;

final class PermissionCatalog
{
    /** @return list<string> */
    public static function keys(): array
    {
        return array_merge(...array_values(self::grouped()));
    }

    /** @return array<string, list<string>> */
    public static function grouped(): array
    {
        return config('pms-permissions');
    }

    public static function assertKnown(string $permission): void
    {
        if (! in_array($permission, self::keys(), true)) {
            throw new InvalidArgumentException("Unknown permission: {$permission}");
        }
    }
}
