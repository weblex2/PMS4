<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** Entfernt die Alttabellen von spatie/laravel-permission (D-21). Rückweg nur über den Dump. */
return new class extends Migration
{
    public function up(): void
    {
        // Reihenfolge wegen der Fremdschlüssel: zuerst die Pivot-Tabellen.
        foreach (['role_has_permissions', 'model_has_roles', 'model_has_permissions', 'roles', 'permissions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
