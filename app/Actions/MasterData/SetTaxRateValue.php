<?php

namespace App\Actions\MasterData;

use App\Models\House\TaxRate;
use App\Models\User;
use App\Support\MasterData\HouseGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class SetTaxRateValue
{
    public function __construct(private readonly HouseGate $gate) {}

    /**
     * Wert anlegen oder ersetzen, auch in der Vergangenheit (D-23, D-24).
     * Gesperrt ist nur ein bereits verwendeter Wert (TaxRateValueRules::isUsed).
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, int $houseId, int $taxRateId, array $data): TaxRate
    {
        $this->gate->authorize($actor, $houseId, 'masterdata.manage');

        $validated = Validator::make($data, TaxRateValueRules::rules(), [], TaxRateValueRules::attributes())->validate();

        return DB::connection('house')->transaction(function () use ($taxRateId, $validated) {
            $tax = TaxRate::query()->lockForUpdate()->findOrFail($taxRateId);
            $value = $tax->values()->where('valid_from', $validated['valid_from'])->first();

            if ($value === null) {
                $tax->values()->create($validated);
            } elseif (bccomp($value->rate, number_format((float) $validated['rate'], 2, '.', ''), 2) !== 0) {
                if (TaxRateValueRules::isUsed($value)) {
                    throw ValidationException::withMessages(['rate' => __('pms.tax_rate.errors.used')]);
                }

                $value->update(['rate' => $validated['rate']]);
            }

            return $tax->load(['values' => fn ($q) => $q->orderBy('valid_from')]);
        });
    }
}
