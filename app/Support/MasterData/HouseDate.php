<?php

namespace App\Support\MasterData;

use App\Support\CurrentHouse;
use Carbon\CarbonImmutable;

/** "Heute" in der Zeitzone des verbundenen Hauses. */
final class HouseDate
{
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(app(CurrentHouse::class)->house->timezone)->startOfDay();
    }
}
