<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Übersetzungs-Overrides aus der Oberfläche (I18N-03). Kein FK auf languages: Werte deaktivierter Sprachen bleiben. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translations', function (Blueprint $table) {
            $table->id();
            $table->string('namespace', 64)->default('*');
            $table->string('group', 128);
            $table->string('key', 191);
            $table->string('locale', 5);
            $table->text('value');
            $table->timestamps();
            $table->unique(['namespace', 'group', 'key', 'locale']);
            $table->index('locale');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translations');
    }
};
