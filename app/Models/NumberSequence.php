<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Definition eines Nummernkreises (zentral). Die Zählerstände stehen in number_counters. */
class NumberSequence extends Model
{
    use Auditable;

    protected $fillable = ['key', 'house_id', 'prefix', 'start_value', 'digits', 'reset', 'gapless', 'is_active'];

    protected $casts = [
        'house_id' => 'integer',
        'start_value' => 'integer',
        'digits' => 'integer',
        'gapless' => 'boolean',
        'is_active' => 'boolean',
    ];

    /** Rechnung und Storno sind immer lückenlos (D-08). */
    public const GAPLESS_KEYS = ['invoice', 'storno'];

    /** "Vergeben" heißt: es gibt einen Zählerstand. */
    public function hasIssuedNumbers(): bool
    {
        return DB::table('number_counters')->where('number_sequence_id', $this->id)->exists();
    }

    /** Aktive Definition des Hauses, sonst die aktive firmenweite (house_id 0). */
    public static function resolve(string $key, int $houseId): self
    {
        return self::query()
            ->where('key', $key)
            ->whereIn('house_id', [$houseId, 0])
            ->where('is_active', true)
            ->orderByDesc('house_id')
            ->firstOrFail();
    }
}
