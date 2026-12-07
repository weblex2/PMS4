<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Eigene Namen, weil Spatie die Tabelle `roles` belegt. */
    public function up(): void
    {
        Schema::create('access_roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->timestamps();
        });

        Schema::create('access_role_permissions', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained('access_roles')->cascadeOnDelete();
            $table->string('permission', 100);
            $table->primary(['role_id', 'permission']);
        });

        Schema::create('access_role_grants', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained('access_roles')->cascadeOnDelete();
            $table->foreignId('target_role_id')->constrained('access_roles')->cascadeOnDelete();
            $table->enum('kind', ['rights', 'assign']);
            $table->primary(['role_id', 'target_role_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_role_grants');
        Schema::dropIfExists('access_role_permissions');
        Schema::dropIfExists('access_roles');
    }
};
