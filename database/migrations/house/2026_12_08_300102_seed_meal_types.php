<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Startwerte; nur additiv, Löschungen durch Benutzer bleiben bestehen. */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection('house');

        $db->transaction(function () use ($db) {
            $now = now();
            $ids = [];

            foreach ([
                ['BF', 'Frühstück', 'Breakfast'],
                ['LP', 'Lunchpaket', 'Packed lunch'],
                ['LU', 'Mittag', 'Lunch'],
                ['DI', 'Abend', 'Dinner'],
                ['HB', 'Halbpension', 'Half board'],
                ['FB', 'Vollpension', 'Full board'],
            ] as [$code, $de, $en]) {
                $ids[$code] = $db->table('meal_types')->insertGetId([
                    'code' => $code, 'name_de' => $de, 'name_en' => $en, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            foreach (['HB' => ['BF', 'DI'], 'FB' => ['BF', 'LU', 'DI']] as $meal => $parts) {
                foreach ($parts as $part) {
                    $db->table('meal_type_components')->insert(['meal_type_id' => $ids[$meal], 'component_id' => $ids[$part]]);
                }
            }
        });
    }
};
