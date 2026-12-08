<?php

namespace App\Actions\MasterData;

use App\Models\House\TaxRate;
use App\Models\User;
use App\Support\MasterData\HouseDate;
use App\Support\MasterData\HouseGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class SetTaxRateValue
{
    public function __construct(private readonly HouseGate $gate) {}

    /**
     * Wert anlegen oder ersetzen. Nachträge in der Vergangenheit sind erlaubt (D-23),
     * ein bereits geltender Wert wird aber nie überschrieben.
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
                if ($validated['valid_from'] <= HouseDate::today()->toDateString()) {
                    throw ValidationException::withMessages(['rate' => __('pms.tax_rate.errors.in_effect')]);
                }

                $value->update(['rate' => $validated['rate']]);
            }

            return $tax->load(['values' => fn ($q) => $q->orderBy('valid_from')]);
        });
    }
}
