<?php

namespace App\Support;

use App\Models\House;

final class CurrentHouse
{
    public function __construct(public readonly ?House $house = null, public readonly bool $available = true) {}
}
