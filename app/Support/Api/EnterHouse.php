<?php

namespace App\Support\Api;

use App\Actions\Houses\AccessibleHouses;
use App\Exceptions\HouseUnavailable;
use App\Models\House;
use App\Models\User;
use App\Services\HouseDatabase;
use App\Support\CurrentHouse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/** Gemeinsamer, zustandsloser Hauszugang für REST und MCP: keine Session, kein Ausweichhaus. */
final class EnterHouse
{
    public function __construct(
        private readonly AccessibleHouses $houses,
        private readonly HouseDatabase $database,
    ) {}

    /** Nicht numerisch, fremd, inaktiv und unbekannt werfen gleich (keine Existenzauskunft). */
    public function handle(User $user, mixed $houseId): House
    {
        $numeric = is_int($houseId) || (is_string($houseId) && ctype_digit($houseId));

        if (! $numeric || ! $this->houses->canAccess($user, (int) $houseId)) {
            throw new AuthorizationException;
        }

        $house = House::query()->findOrFail((int) $houseId);

        try {
            // Gilt nur im aktuellen Prozess, daher bei jedem Aufruf neu.
            $this->database->connect($house);
        } catch (RuntimeException $e) {
            Log::warning('Haus-Datenbank nicht verfügbar', ['house_id' => $house->id, 'error' => $e->getMessage()]);

            throw new HouseUnavailable($e);
        }

        app()->instance(CurrentHouse::class, new CurrentHouse($house));

        return $house;
    }
}
