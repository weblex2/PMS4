<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Der zusammengesetzte FK räumt beim Hausentzug alle Zeilen des Paares ab. */
    public function up(): void
    {
        Schema::create('user_house_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('house_id');
            $table->foreignId('role_id')->constrained('access_roles')->restrictOnDelete();
            $table->primary(['user_id', 'house_id', 'role_id']);
            $table->foreign(['house_id', 'user_id'])->references(['house_id', 'user_id'])->on('house_user')->cascadeOnDelete();
        });

        Schema::create('user_house_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('house_id');
            $table->string('permission', 100);
            $table->enum('effect', ['allow', 'deny']);
            $table->timestamps();
            $table->primary(['user_id', 'house_id', 'permission']);
            $table->foreign(['house_id', 'user_id'])->references(['house_id', 'user_id'])->on('house_user')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_house_permissions');
        Schema::dropIfExists('user_house_roles');
    }
};
