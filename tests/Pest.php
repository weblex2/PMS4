<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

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
    foreach (DB::select('SHOW DATABASES LIKE ?', [str_replace('_', '\_', $prefix).'%']) as $row) {
        DB::statement('DROP DATABASE `'.array_values((array) $row)[0].'`');
    }
}
