<?php

namespace App\Actions\MasterData;

use App\Models\House\TaxRateValue;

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

    /**
     * Einziger Haken für die Sperre ab Verwendung (D-24): Ein Wert, mit dem abgerechnet
     * wurde, darf weder geändert noch gelöscht werden. Rechnungen gibt es erst ab Phase 10;
     * bis dahin ist kein Wert verwendet. Phase 10 muss hier die Prüfung gegen Rechnungen ergänzen.
     */
    public static function isUsed(TaxRateValue $value): bool
    {
        return false;
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return ['valid_from' => __('pms.tax_rate.fields.valid_from'), 'rate' => __('pms.tax_rate.fields.rate')];
    }
}
