<?php

namespace App\Http\Resources\V1;

use App\Models\House\GuestCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin GuestCategory */
class GuestCategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name_de' => $this->name_de,
            'name_en' => $this->name_en,
            'age_from' => $this->age_from,
            'age_to' => $this->age_to,
            'is_companion' => $this->is_companion,
            'is_active' => $this->is_active,
        ];
    }
}
