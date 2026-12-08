<?php

namespace App\Actions\Inventory;

use App\Models\House\UnitBlock;
use App\Models\User;
use App\Support\MasterData\HouseGate;
use Illuminate\Database\Eloquent\Builder;

final class ListUnitBlocks
{
    public function __construct(private readonly HouseGate $gate) {}

    public function query(User $actor, int $houseId): Builder
    {
        $this->gate->authorize($actor, $houseId, 'units.block', 'masterdata.view');

        return UnitBlock::query();
    }
}
