<?php

namespace App\Http\Resources\V1;

use App\Models\NumberSequence;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin NumberSequence */
class NumberSequenceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'house_id' => $this->house_id,
            'prefix' => $this->prefix,
            'start_value' => $this->start_value,
            'digits' => $this->digits,
            'reset' => $this->reset,
            'gapless' => $this->gapless,
            'is_active' => $this->is_active,
            'has_numbers' => $this->hasIssuedNumbers(),
        ];
    }
}
