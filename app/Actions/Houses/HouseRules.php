<?php

namespace App\Actions\Houses;

/** Gemeinsame Validierungsregeln für Haus-Stammdaten (D-R9, T-13-01). */
final class HouseRules
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        $time = ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/'];

        return [
            'name' => ['required', 'string', 'max:150'],
            'street' => ['nullable', 'string', 'max:255'],
            'zip' => ['nullable', 'string', 'max:10'],
            'city' => ['nullable', 'string', 'max:255'],
            'country' => ['required', 'in:DE,AT,CH,IT,FR,NL,ES,CZ,PL'],
            'tax_number' => ['nullable', 'string', 'max:30'],
            'vat_id' => ['nullable', 'string', 'max:20', 'regex:/^[A-Z]{2}[A-Z0-9]{2,12}$/'],
            'currency' => ['required', 'in:EUR,CHF'],
            'timezone' => ['required', 'timezone:all'],
            'check_in_time' => $time,
            'check_out_time' => $time,
            'is_active' => ['boolean'],
            'logo_path' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @param array<string, mixed> $data */
    public static function normalize(array $data): array
    {
        if (isset($data['vat_id']) && is_string($data['vat_id'])) {
            $data['vat_id'] = strtoupper(trim($data['vat_id']));
            if ($data['vat_id'] === '') {
                $data['vat_id'] = null;
            }
        }

        return $data;
    }
}
