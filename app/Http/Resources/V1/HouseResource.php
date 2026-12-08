<?php

namespace App\Http\Resources\V1;

use App\Models\House;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin House */
class HouseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'street' => $this->street,
            'zip' => $this->zip,
            'city' => $this->city,
            'country' => $this->country,
            'tax_number' => $this->tax_number,
            'vat_id' => $this->vat_id,
            'currency' => $this->currency,
            'timezone' => $this->timezone,
            'check_in_time' => $this->check_in_time,
            'check_out_time' => $this->check_out_time,
            'is_active' => $this->is_active,
        ];
    }
}
