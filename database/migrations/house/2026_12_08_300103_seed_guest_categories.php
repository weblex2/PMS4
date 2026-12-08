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

            foreach ([
                ['Schüler', 'Pupil', false],
                ['Lehrer', 'Teacher', true],
                ['Begleiter', 'Companion', true],
                ['Erwachsene', 'Adult', false],
                ['Familie', 'Family', false],
            ] as [$de, $en, $companion]) {
                $db->table('guest_categories')->insert([
                    'name_de' => $de, 'name_en' => $en, 'is_companion' => $companion, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        });
    }
};
