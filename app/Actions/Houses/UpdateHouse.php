<?php

namespace App\Actions\Houses;

use App\Models\House;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;

final class UpdateHouse
{
    /** @param array<string, mixed> $data */
    public function handle(User $actor, House $house, array $data): House
    {
        if (! $actor->is_active || ! $actor->is_admin) {
            throw new AuthorizationException;
        }

        $merged = HouseRules::normalize(
            array_merge($house->only(array_keys(HouseRules::rules())), $data)
        );

        $validated = Validator::make($merged, HouseRules::rules())->validate();

        $house->fill($validated)->save();

        return $house;
    }
}
