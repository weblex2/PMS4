<?php

namespace App\Http\Resources\V1;

use App\Models\House\RoomType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RoomType */
class RoomTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name_de' => $this->name_de,
            'name_en' => $this->name_en,
            'max_occupancy' => $this->max_occupancy,
            'is_dorm' => $this->is_dorm,
            'is_active' => $this->is_active,
            'amenity_ids' => $this->amenities->modelKeys(),
        ];
    }
}
