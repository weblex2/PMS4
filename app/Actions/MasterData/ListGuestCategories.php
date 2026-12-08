<?php

namespace App\Actions\MasterData;

use App\Models\House\GuestCategory;
use App\Models\User;
use App\Support\MasterData\HouseGate;
use Illuminate\Database\Eloquent\Builder;

final class ListGuestCategories
{
    public function __construct(private readonly HouseGate $gate) {}

    public function query(User $actor, int $houseId): Builder
    {
        $this->gate->authorize($actor, $houseId, 'masterdata.view', 'masterdata.manage');

        return GuestCategory::query();
    }
}
