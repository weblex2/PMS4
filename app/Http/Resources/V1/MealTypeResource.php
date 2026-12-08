<?php

namespace App\Http\Resources\V1;

use App\Models\House\MealType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MealType */
class MealTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name_de' => $this->name_de,
            'name_en' => $this->name_en,
            'is_active' => $this->is_active,
            'component_ids' => $this->components->pluck('id')->sort()->values()->all(),
        ];
    }
}
