<?php

it('defines a house connection based on mariadb without a database', function () {
    $house = config('database.connections.house');
    $main  = config('database.connections.mariadb');

    expect($house)->toBeArray()
        ->and($house['driver'])->toBe('mariadb')
        ->and($house['database'])->toBeNull()
        ->and($house['host'])->toBe($main['host'])
        ->and($house['port'])->toBe($main['port'])
        ->and($house['username'])->toBe($main['username'])
        ->and($house['charset'])->toBe('utf8mb4')
        ->and($house['collation'])->toBe('utf8mb4_unicode_ci');
});

it('reads the house database prefix from config', function () {
    expect(config('pms.house_db_prefix'))->toBe('pms_test_house_');
});

it('falls back to pms_house_ as default prefix', function () {
    $config = require base_path('config/pms.php');
    // env in tests is set, so check the literal default in the file
    expect(file_get_contents(base_path('config/pms.php')))
        ->toContain("env('PMS_HOUSE_DB_PREFIX', 'pms_house_')")
        ->and($config)->toHaveKey('house_db_prefix');
});
