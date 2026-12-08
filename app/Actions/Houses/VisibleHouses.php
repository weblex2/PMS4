<?php

namespace App\Actions\Houses;

use App\Models\House;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

/** Häuser, deren Stammdaten der Akteur lesen darf; Admins sehen auch inaktive. */
final class VisibleHouses
{
    public function __construct(private readonly AccessibleHouses $houses) {}

    public function query(User $actor): Builder
    {
        $query = House::query();

        if ($actor->is_active && $actor->is_admin) {
            return $query;
        }

        return $query->whereKey($actor->is_active ? $this->houses->forUser($actor)->modelKeys() : []);
    }

    /** Unbekannt und fremd werfen gleich, damit sich keine IDs erraten lassen. */
    public function find(User $actor, int $id): House
    {
        return $this->query($actor)->whereKey($id)->first() ?? throw new AuthorizationException;
    }
}
