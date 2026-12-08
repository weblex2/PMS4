<?php

namespace App\Support\MasterData;

use App\Exceptions\HouseUnavailable;
use App\Models\User;
use App\Support\CurrentHouse;
use App\Support\Rights\EffectivePermissions;
use Illuminate\Auth\Access\AuthorizationException;

/** Erste Zeile jeder Haus-Action: Recht vorhanden und genau dieses Haus verbunden. */
final class HouseGate
{
    public function __construct(private readonly EffectivePermissions $permissions) {}

    /** Eines der genannten Rechte genügt. */
    public function authorize(User $actor, int $houseId, string ...$anyOf): void
    {
        // Erst beim Aufruf auflösen: das Haus kann sich im Prozess ändern.
        $current = app(CurrentHouse::class);

        if (! $this->permissions->canAny($actor, $houseId, array_values($anyOf)) || $current->house?->id !== $houseId) {
            throw new AuthorizationException;
        }

        if (! $current->available) {
            throw new HouseUnavailable;
        }
    }
}
