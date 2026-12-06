<?php

use Illuminate\Support\Facades\DB;

it('runs against the pms_test database only', function () {
    expect(config('database.connections.mariadb.database'))->toBe('pms_test')
        ->and(DB::selectOne('SELECT DATABASE() AS d')->d)->toBe('pms_test');
});

it('uses the test prefix and disables auto provisioning', function () {
    expect(str_starts_with((string) config('pms.house_db_prefix'), 'pms_test_'))->toBeTrue()
        ->and(config('pms.auto_provision'))->toBeFalse()
        ->and(file_get_contents(base_path('config/pms.php')))->toContain("env('PMS_AUTO_PROVISION', true)");
});

it('uses German locale in tests', function () {
    expect(app()->getLocale())->toBe('de')
        ->and(config('app.fallback_locale'))->toBe('de');
});

it('refuses to drop databases when the prefix is not a test prefix', function () {
    $old = config('pms.house_db_prefix');
    config(['pms.house_db_prefix' => 'pms_house_']);
    try {
        expect(fn () => dropTestHouseDatabases())->toThrow(RuntimeException::class);
    } finally {
        config(['pms.house_db_prefix' => $old]);
    }
});

it('drops test house databases without ending the test transaction', function () {
    $admin = DB::connectUsing('house_admin', array_merge(config('database.connections.house'), ['database' => null]), force: true);
    $admin->statement('CREATE DATABASE `pms_test_house_999999`');

    dropTestHouseDatabases();

    $left = DB::selectOne("SELECT COUNT(*) AS c FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = 'pms_test_house_999999'")->c;
    expect($left)->toBe(0)
        ->and(config('database.connections.house.database'))->toBeNull()
        ->and(DB::connection()->transactionLevel())->toBeGreaterThan(0);
});
