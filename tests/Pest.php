<?php

use App\Models\AccessRole;
use App\Models\House;
use App\Services\HouseDatabase;
use App\Support\CurrentHouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->afterEach(fn () => dropTestHouseDatabases())
    ->in('Feature');

// Echte Commits für Zwei-Prozess-Tests, daher ohne RefreshDatabase (seriell, nur pms_test).
pest()->extend(TestCase::class)
    ->beforeEach(function () {
        if (DB::connection()->getDatabaseName() !== 'pms_test') {
            throw new RuntimeException('Refusing to migrate:fresh outside pms_test');
        }
        Artisan::call('migrate:fresh');
    })
    ->afterEach(function () {
        RefreshDatabaseState::$migrated = false;
        dropTestHouseDatabases();
    })
    ->in('Concurrency');

/** Startrolle aus Migration 100004. */
function startRole(string $name): AccessRole
{
    return AccessRole::query()->where('name', $name)->firstOrFail();
}

/** Aktives Haus mit angelegter und migrierter Haus-DB. */
function readyHouse(string $name): House
{
    $house = House::factory()->create(['name' => $name, 'is_active' => true]);
    $db = app(HouseDatabase::class);
    $db->create($house);
    $db->migrate($house);

    return $house;
}

/** Name der DB, mit der die house-Verbindung gerade spricht. */
function connectedDb(): string
{
    return DB::connection('house')->selectOne('SELECT DATABASE() AS d')->d;
}

/** Haus verbinden und als aktuelles Haus setzen, ohne HTTP-Aufruf. */
function enterTestHouse(House $house): void
{
    app(HouseDatabase::class)->connect($house);
    app()->instance(CurrentHouse::class, new CurrentHouse($house));
}

/**
 * Drops all house databases with the test prefix (see .planning/phase-1/TEST-STRATEGY.md).
 * Refuses to run unless the prefix starts with "pms_test_".
 */
function dropTestHouseDatabases(): void
{
    $prefix = (string) config('pms.house_db_prefix', '');
    if (! str_starts_with($prefix, 'pms_test_')) {
        throw new RuntimeException('Refusing to drop non-test databases');
    }
    // Eigene Verbindung: DDL auf der Default-Verbindung beendet die RefreshDatabase-Transaktion (D-R5).
    $admin = DB::connectUsing('house_admin', array_merge(config('database.connections.house'), ['database' => null]), force: true);
    foreach ($admin->select('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE ?', [str_replace('_', '\\_', $prefix).'%']) as $row) {
        $admin->statement('DROP DATABASE `'.$row->SCHEMA_NAME.'`');
    }
    config(['database.connections.house.database' => null]);
    DB::purge('house');
}

/** API-Adresse; die Transport-Schranke lässt nur HTTPS durch (D-05). */
function apiUrl(string $path = 'me'): string
{
    return 'https://localhost/api/v1/'.$path;
}

/** Ein API-Aufruf mit eigenem Token-Header; Guards vergessen, sonst bleibt der vorige Benutzer angemeldet. */
function apiGet(?string $token, string $path = 'me', array $headers = [])
{
    app('auth')->forgetGuards();

    $test = test()->flushHeaders();

    return ($token ? $test->withToken($token) : $test)->getJson(apiUrl($path), $headers);
}

/** Schreibender API-Aufruf, sonst wie apiGet. */
function apiSend(string $method, ?string $token, string $path, array $data = [])
{
    app('auth')->forgetGuards();

    $test = test()->flushHeaders();

    return ($token ? $test->withToken($token) : $test)->json($method, apiUrl($path), $data);
}

/** Ein JSON-RPC-Aufruf an /mcp mit eigenem Token-Header. */
function mcpCall(?string $token, string $method, array $params = [])
{
    app('auth')->forgetGuards();

    $test = test()->flushHeaders();

    return ($token ? $test->withToken($token) : $test)
        ->postJson('https://localhost/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params]);
}
