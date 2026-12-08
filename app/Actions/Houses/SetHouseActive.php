<?php

namespace App\Actions\Houses;

use App\Models\House;
use App\Models\User;
use App\Services\HouseDatabase;
use Illuminate\Auth\Access\AuthorizationException;

/** Aktivieren/Deaktivieren statt Löschen (D-10). */
final class SetHouseActive
{
    public function __construct(
        private readonly HouseDatabase $houseDatabase,
        private readonly ProvisionHouseDatabase $provision,
    ) {}

    public function handle(User $actor, House $house, bool $active): House
    {
        if (! $actor->is_active || ! $actor->is_admin) {
            throw new AuthorizationException;
        }

        if ($active && config('pms.auto_provision') && ! $this->houseDatabase->exists($house)) {
            $this->provision->handle($house);
        }

        $house->is_active = $active;
        $house->save();

        return $house;
    }
}
