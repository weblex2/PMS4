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

            foreach ([0, 7, 19] as $rate) {
                $id = $db->table('tax_rates')->insertGetId(['name' => $rate.' %', 'created_at' => $now, 'updated_at' => $now]);
                $db->table('tax_rate_values')->insert([
                    'tax_rate_id' => $id, 'valid_from' => '2021-01-01', 'rate' => $rate,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        });
    }
};
