<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('number_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30);
            // 0 = firmenweit; NULL wäre im Unique-Index nicht eindeutig.
            $table->unsignedBigInteger('house_id')->default(0);
            $table->string('prefix', 30)->default('');
            $table->unsignedBigInteger('start_value')->default(1);
            $table->unsignedTinyInteger('digits')->default(4);
            $table->enum('reset', ['never', 'yearly']);
            $table->boolean('gapless');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['key', 'house_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('number_sequences');
    }
};
