<?php

namespace App\Actions\Inventory;

use App\Models\House\UnitBlock;
use App\Models\User;
use App\Support\MasterData\HouseGate;
use Illuminate\Support\Facades\DB;

final class DeleteUnitBlock
{
    public function __construct(private readonly HouseGate $gate) {}

    /** Aufheben. Der Audit-Eintrag entsteht über das Model und gehört zur selben Transaktion. */
    public function handle(User $actor, int $houseId, int $id): void
    {
        $this->gate->authorize($actor, $houseId, 'units.block');

        DB::connection('house')->transaction(fn () => UnitBlock::query()->lockForUpdate()->findOrFail($id)->delete());
    }
}
