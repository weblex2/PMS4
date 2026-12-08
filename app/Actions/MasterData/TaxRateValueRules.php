<?php

namespace App\Actions\MasterData;

/** Regeln eines Wertes, gemeinsam für ersten und weitere Werte. */
final class TaxRateValueRules
{
    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return [
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'rate' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
        ];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return ['valid_from' => __('pms.tax_rate.fields.valid_from'), 'rate' => __('pms.tax_rate.fields.rate')];
    }
}
