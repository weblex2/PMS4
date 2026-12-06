<?php

namespace App\Actions\Houses;

use App\Exceptions\HouseProvisioningFailed;
use App\Models\House;
use Illuminate\Support\Facades\Validator;
use Throwable;

final class CreateHouse
{
    /** @param array<string, mixed> $data */
    public function handle(array $data): House
    {
        $data = HouseRules::normalize(array_merge([
            'country' => 'DE',
            'currency' => 'EUR',
            'timezone' => 'Europe/Berlin',
            'check_in_time' => '15:00',
            'check_out_time' => '11:00',
            'is_active' => true,
        ], array_filter($data, fn ($v) => $v !== null)));

        $validated = Validator::make($data, HouseRules::rules())->validate();

        $house = new House($validated);

        try {
            // Der Observer (created) stellt die Haus-DB bereit (D-R1/D-R14).
            $house->save();
        } catch (Throwable $e) {
            if ($house->exists) {
                $house->is_active = false;
                $house->save();

                throw new HouseProvisioningFailed($house, previous: $e);
            }

            throw $e;
        }

        return $house;
    }
}
