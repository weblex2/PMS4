<?php

namespace App\Actions\Inventory;

use App\Models\House\Room;
use App\Models\User;
use App\Support\MasterData\HouseGate;
use Illuminate\Database\Eloquent\Builder;

final class ListRooms
{
    public function __construct(private readonly HouseGate $gate) {}

    public function query(User $actor, int $houseId): Builder
    {
        $this->gate->authorize($actor, $houseId, 'masterdata.view', 'masterdata.manage');

        return Room::query();
    }
}
