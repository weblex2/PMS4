<?php

namespace App\Services;

use App\Models\House;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

final class HouseDatabase
{
    /**
     * Legt die Datenbank des Hauses an. DDL läuft nur über die eigene Verbindung
     * house_admin, damit die Transaktion der Default-Verbindung unberührt bleibt (D-R5).
     */
    public function create(House $house): string
    {
        $name = $this->assertValidName($house);

        if ($this->exists($house)) {
            throw new RuntimeException("Datenbank $name existiert bereits");
        }

        $this->adminConnection()->statement(
            "CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );

        return $name;
    }

    public function exists(House $house): bool
    {
        $name = $this->assertValidName($house);

        return DB::selectOne(
            'SELECT COUNT(*) AS c FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?',
            [$name]
        )->c > 0;
    }

    /** Injection-Schranke: Backtick-Identifier lassen sich nicht binden. */
    private function assertValidName(House $house): string
    {
        $name = $house->databaseName();
        $prefix = (string) config('pms.house_db_prefix');

        if ($prefix === '' || ! str_starts_with($name, $prefix) || ! preg_match('/^[a-z0-9_]+$/', $name)) {
            throw new InvalidArgumentException("Ungültiger Datenbankname: $name");
        }

        return $name;
    }

    private function adminConnection(): Connection
    {
        return DB::connectUsing(
            'house_admin',
            array_merge(config('database.connections.house'), ['database' => null]),
            force: true
        );
    }
}
