<?php

namespace App\Http\Resources\V1;

use App\Models\House\UnitBlock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin UnitBlock */
class UnitBlockResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'unit_id' => $this->unit_id,
            'kind' => $this->kind,
            'starts_on' => $this->starts_on->toDateString(),
            // Exklusiv: an diesem Tag ist die Unit wieder frei.
            'ends_on' => $this->ends_on->toDateString(),
            'reason' => $this->reason,
        ];
    }
}
