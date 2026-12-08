<?php

namespace App\Http\Resources\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'name' => $this->name,
            'email' => $this->email,
            'locale' => $this->locale,
            'is_admin' => $this->is_admin,
            'is_active' => $this->is_active,
            // Nur in den Benutzer-Endpunkten geladen; /me bleibt ohne Hausliste.
            'house_ids' => $this->whenLoaded('houses', fn () => $this->houses->pluck('id')->sort()->values()->all()),
        ];
    }
}
