<?php

namespace App\Actions\Houses;

use App\Enums\Role;
use App\Models\House;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** Einzige Wahrheit für Hauszugriff (D-R8, D-R14). */
final class AccessibleHouses
{
    /** @return Collection<int, House> */
    public function forUser(User $user): Collection
    {
        $query = $this->isAdmin($user)
            ? House::query()
            : $user->houses();

        return $query->where('houses.is_active', true)->orderBy('houses.name')->get();
    }

    public function canAccess(User $user, House|int $house): bool
    {
        $model = $house instanceof House ? $house : House::query()->find($house);

        if (! $model || ! $model->is_active) {
            return false;
        }

        return $this->isAdmin($user) || $user->hasHouse($model);
    }

    private function isAdmin(User $user): bool
    {
        return $user->hasRole(Role::Admin->value);
    }
}
