<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meal_type_components', function (Blueprint $table) {
            $table->foreignId('meal_type_id')->constrained('meal_types')->restrictOnDelete();
            $table->foreignId('component_id')->constrained('meal_types')->restrictOnDelete();
            $table->primary(['meal_type_id', 'component_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_type_components');
    }
};
