<?php

namespace App\Actions\Numbering;

use App\Models\House;
use App\Models\NumberSequence;

/** Vorbelegung eines Hauses (D-20). Idempotent; vorhandene Kreise, auch inaktive, bleiben unverändert. */
final class SeedHouseNumberSequences
{
    private const DEFAULTS = [
        'invoice' => ['prefix' => 'R{YEAR}-', 'reset' => 'yearly', 'gapless' => true],
        'storno' => ['prefix' => 'S{YEAR}-', 'reset' => 'yearly', 'gapless' => true],
        'reservation' => ['prefix' => 'RES-', 'reset' => 'never', 'gapless' => false],
    ];

    public function handle(House $house): void
    {
        foreach (self::DEFAULTS as $key => $attributes) {
            // Eine firmenweite Definition gilt auch für dieses Haus.
            if (NumberSequence::query()->where('key', $key)->whereIn('house_id', [0, $house->id])->exists()) {
                continue;
            }

            NumberSequence::query()->createOrFirst(
                ['key' => $key, 'house_id' => $house->id],
                $attributes + ['start_value' => 1, 'digits' => 4, 'is_active' => true],
            );
        }
    }
}
