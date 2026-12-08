<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Startwerte (D-06, D-07, D-20), bewusst ohne Klassen aus app/. Vorhandene Kreise bleiben unverändert. */
return new class extends Migration
{
    /** key => [prefix, reset, gapless] */
    private const COMPANY = [
        'guest' => ['G-', 'never', false],
        'debtor' => ['D-', 'never', false],
    ];

    private const PER_HOUSE = [
        'invoice' => ['R{YEAR}-', 'yearly', true],
        'storno' => ['S{YEAR}-', 'yearly', true],
        'reservation' => ['RES-', 'never', false],
    ];

    public function up(): void
    {
        $this->insert(self::COMPANY, 0);

        foreach (DB::table('houses')->pluck('id') as $houseId) {
            $this->insert(self::PER_HOUSE, $houseId);
        }
    }

    public function down(): void
    {
        // Bewusst leer: Startwerte lassen sich nicht von später gepflegten Kreisen unterscheiden.
    }

    private function insert(array $sequences, int $houseId): void
    {
        foreach ($sequences as $key => [$prefix, $reset, $gapless]) {
            DB::table('number_sequences')->insertOrIgnore([
                'key' => $key,
                'house_id' => $houseId,
                'prefix' => $prefix,
                'reset' => $reset,
                'gapless' => $gapless,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
};
