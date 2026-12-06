<?php

namespace App\Observers;

use App\Actions\Houses\ProvisionHouseDatabase;
use App\Models\House;

class HouseObserver
{
    /** Bewusst kein deleted/forceDeleted: Produktionscode löscht nie Datenbanken (D-10). */
    public function created(House $house): void
    {
        if (! config('pms.auto_provision')) {
            return;
        }

        app(ProvisionHouseDatabase::class)->handle($house);
    }
}
