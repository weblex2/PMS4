<?php

namespace App\Http\Resources\V1;

use App\Models\House\Amenity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Amenity */
class AmenityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name_de' => $this->name_de,
            'name_en' => $this->name_en,
            'is_active' => $this->is_active,
        ];
    }
}
