<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('number_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('number_sequence_id')->constrained()->restrictOnDelete();
            // 0 = ohne Jahreswechsel, sonst das Jahr.
            $table->unsignedSmallInteger('period');
            $table->unsignedBigInteger('next_value');
            $table->unique(['number_sequence_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('number_counters');
    }
};
