<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sprachen (I18N-04). Startzeilen de/en bewusst ohne Klassen aus app/. Sprachen werden nie gelöscht, nur deaktiviert. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('languages', function (Blueprint $table) {
            $table->id();
            $table->string('code', 5)->unique();
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();
        DB::table('languages')->insert([
            ['code' => 'de', 'name' => 'Deutsch', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'en', 'name' => 'English', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('languages');
    }
};
