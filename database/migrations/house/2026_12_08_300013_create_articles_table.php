<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->string('name_de');
            $table->string('name_en');
            $table->foreignId('article_group_id')->constrained('article_groups')->restrictOnDelete();
            $table->string('unit', 20);
            $table->foreignId('tax_rate_id')->constrained('tax_rates')->restrictOnDelete();
            $table->string('revenue_account', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('articles');
    }
};
