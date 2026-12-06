<?php

namespace App\Actions\Houses;

use App\Models\House;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

final class SwitchHouse
{
    public function __construct(private readonly AccessibleHouses $accessible) {}

    public function handle(User $user, int $houseId): House
    {
        if (! $user->is_active || ! $this->accessible->canAccess($user, $houseId)) {
            throw new AuthorizationException();
        }

        session(['house_id' => $houseId]);

        return House::query()->findOrFail($houseId);
    }
}
