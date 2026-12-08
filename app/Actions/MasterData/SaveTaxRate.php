<?php

namespace App\Actions\MasterData;

use App\Models\House\TaxRate;
use App\Models\User;
use App\Support\MasterData\HouseGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class SaveTaxRate
{
    public function __construct(private readonly HouseGate $gate) {}

    /**
     * Ohne id anlegen, samt erstem Wert (valid_from, rate). Mit id nur Name und Status;
     * Werte ändert SetTaxRateValue.
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, int $houseId, array $data, ?int $id = null): TaxRate
    {
        $this->gate->authorize($actor, $houseId, 'masterdata.manage');

        $tax = $id === null ? new TaxRate : TaxRate::query()->findOrFail($id);
        $data = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data);
        $present = $id === null ? ['required'] : ['sometimes', 'required'];

        $validated = Validator::make($data, [
            'name' => [...$present, 'string', 'max:50', Rule::unique(TaxRate::class, 'name')->ignore($id)],
            'is_active' => ['sometimes', 'boolean'],
            ...($id === null ? TaxRateValueRules::rules() : ['valid_from' => ['prohibited'], 'rate' => ['prohibited']]),
        ], [], ['name' => __('pms.tax_rate.fields.name'), ...TaxRateValueRules::attributes()])->validate();

        DB::connection('house')->transaction(function () use ($tax, $validated, $id) {
            $tax->fill($validated)->save();

            if ($id === null) {
                $tax->values()->create(['valid_from' => $validated['valid_from'], 'rate' => $validated['rate']]);
            }
        });

        return $tax->load(['values' => fn ($q) => $q->orderBy('valid_from')]);
    }
}
