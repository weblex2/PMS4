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

            foreach ([['Logis', 'Accommodation'], ['Verpflegung', 'Food and beverage'], ['Extras', 'Extras']] as [$de, $en]) {
                $db->table('article_groups')->insert(['name_de' => $de, 'name_en' => $en, 'created_at' => $now, 'updated_at' => $now]);
            }
        });
    }
};
