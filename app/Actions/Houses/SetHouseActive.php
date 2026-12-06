<?php

namespace App\Actions\Houses;

use App\Models\House;
use App\Services\HouseDatabase;

/** Aktivieren/Deaktivieren statt Löschen (D-10). */
final class SetHouseActive
{
    public function __construct(
        private readonly HouseDatabase $houseDatabase,
        private readonly ProvisionHouseDatabase $provision,
    ) {}

    public function handle(House $house, bool $active): House
    {
        if ($active && config('pms.auto_provision') && ! $this->houseDatabase->exists($house)) {
            $this->provision->handle($house);
        }

        $house->is_active = $active;
        $house->save();

        return $house;
    }
}
