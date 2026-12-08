<?php

namespace App\Http\Resources\V1;

use App\Models\House\Unit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Unit */
class UnitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'room_id' => $this->room_id,
            'kind' => $this->kind,
            'label' => $this->label,
            'is_active' => $this->is_active,
        ];
    }
}
