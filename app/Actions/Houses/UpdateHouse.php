<?php

namespace App\Actions\Houses;

use App\Models\House;
use Illuminate\Support\Facades\Validator;

final class UpdateHouse
{
    /** @param array<string, mixed> $data */
    public function handle(House $house, array $data): House
    {
        $merged = HouseRules::normalize(
            array_merge($house->only(array_keys(HouseRules::rules())), $data)
        );

        $validated = Validator::make($merged, HouseRules::rules())->validate();

        $house->fill($validated)->save();

        return $house;
    }
}
