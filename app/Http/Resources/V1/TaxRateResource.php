<?php

namespace App\Http\Resources\V1;

use App\Models\House\TaxRate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TaxRate */
class TaxRateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'is_active' => $this->is_active,
            'values' => $this->values->map(fn ($v) => [
                'id' => $v->id,
                'valid_from' => $v->valid_from->toDateString(),
                'rate' => $v->rate,
            ])->values()->all(),
        ];
    }
}
