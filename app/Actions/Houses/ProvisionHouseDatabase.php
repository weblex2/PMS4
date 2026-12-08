<?php

namespace App\Actions\Houses;

use App\Actions\Numbering\SeedHouseNumberSequences;
use App\Models\House;
use App\Services\HouseDatabase;

/**
 * Legt die Haus-DB an (falls nötig), migriert sie und belegt die Nummernkreise vor. Idempotent, löscht nie etwas (D-10).
 *
 * Gemeinsame Fachlogik für Observer, Filament, API und MCP (D-R14).
 *
 * Achtung: Queue-Jobs, die diese Action aufrufen, müssen die house_id im Payload
 * tragen, da die Verbindung `house` nur im aktuellen Prozess gilt (Research Pitfall 4).
 */
final class ProvisionHouseDatabase
{
    public function __construct(
        private readonly HouseDatabase $houseDatabase,
        private readonly SeedHouseNumberSequences $seedNumberSequences,
    ) {}

    public function handle(House $house): void
    {
        if (! $this->houseDatabase->exists($house)) {
            $this->houseDatabase->create($house);
        }

        $this->houseDatabase->migrate($house);
        $this->seedNumberSequences->handle($house);
    }
}
