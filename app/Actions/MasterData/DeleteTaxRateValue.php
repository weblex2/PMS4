<?php

namespace App\Actions\MasterData;

use App\Models\House\TaxRate;
use App\Models\User;
use App\Support\MasterData\HouseDate;
use App\Support\MasterData\HouseGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeleteTaxRateValue
{
    public function __construct(private readonly HouseGate $gate) {}

    /** Nur künftige Werte, und nie den einzigen eines Satzes. */
    public function handle(User $actor, int $houseId, int $taxRateId, int $valueId): void
    {
        $this->gate->authorize($actor, $houseId, 'masterdata.manage');

        DB::connection('house')->transaction(function () use ($taxRateId, $valueId) {
            $tax = TaxRate::query()->lockForUpdate()->findOrFail($taxRateId);
            $value = $tax->values()->findOrFail($valueId);

            $error = match (true) {
                $value->valid_from->toDateString() <= HouseDate::today()->toDateString() => 'delete_in_effect',
                $tax->values()->count() === 1 => 'delete_last',
                default => null,
            };

            if ($error !== null) {
                throw ValidationException::withMessages(['value' => __('pms.tax_rate.errors.'.$error)]);
            }

            $value->delete();
        });
    }
}
