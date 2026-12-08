<?php

namespace App\Http\Resources\V1;

use App\Models\House\Room;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Room */
class RoomResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'floor' => $this->floor,
            'room_type_id' => $this->room_type_id,
            'gender' => $this->gender,
            'is_active' => $this->is_active,
            'units' => UnitResource::collection($this->units),
        ];
    }
}
