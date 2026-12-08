<?php

namespace App\Actions\Rights;

use App\Models\House;
use App\Models\User;
use App\Support\Rights\EffectivePermissions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Benutzer eines Hauses: einzige Wahrheit für die Sichtbarkeit (D-R14). */
final class HouseUsers
{
    public function __construct(
        private readonly DelegationRules $delegation,
        private readonly EffectivePermissions $permissions,
    ) {}

    /** @return Collection<int, House> Häuser, deren Benutzer der Akteur ansehen darf (D-19, D-07). */
    public function viewableHouses(User $actor): Collection
    {
        return $this->delegation->housesFor($actor)->toBase()
            ->filter(fn (House $house): bool => $this->permissions->can($actor, $house->id, 'users.view'))
            ->values();
    }

    public function query(User $actor, int $houseId): Builder
    {
        if (! $this->viewableHouses($actor)->contains('id', $houseId)) {
            throw new AuthorizationException;
        }

        return User::query()
            ->whereHas('houses', fn (Builder $query) => $query->whereKey($houseId))
            ->when(! $actor->is_admin, fn (Builder $query) => $query->where('is_admin', false));
    }

    /** Unbekannt, ausserhalb des Hauses und verborgen werfen gleich. */
    public function find(User $actor, int $houseId, int $userId): User
    {
        return $this->query($actor, $houseId)->whereKey($userId)->first() ?? throw new AuthorizationException;
    }
}
