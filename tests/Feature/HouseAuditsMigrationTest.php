<?php

use App\Models\House;
use App\Services\HouseDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function migrateFreshHouseForAuditTest(): House
{
    $house = House::factory()->create();
    $db = app(HouseDatabase::class);
    $db->create($house);
    $db->connect($house);
    Artisan::call('migrate', [
        '--database' => 'house',
        '--path' => 'database/migrations/house',
        '--force' => true,
    ]);

    return $house;
}

it('creates the audits table in a house database', function () {
    migrateFreshHouseForAuditTest();

    $schema = Schema::connection('house');
    expect($schema->hasTable('audits'))->toBeTrue()
        ->and($schema->hasColumns('audits', [
            'id', 'user_id', 'user_name', 'event', 'auditable_type',
            'auditable_id', 'old_values', 'new_values', 'created_at',
        ]))->toBeTrue()
        ->and($schema->hasColumn('audits', 'updated_at'))->toBeFalse();
});

it('fills created_at automatically', function () {
    migrateFreshHouseForAuditTest();

    DB::connection('house')->table('audits')->insert([
        'event' => 'created', 'auditable_type' => 'Test', 'auditable_id' => 1,
    ]);

    expect(DB::connection('house')->table('audits')->value('created_at'))->not->toBeNull();
});

it('records the migration in the house database only', function () {
    migrateFreshHouseForAuditTest();

    expect(DB::connection('house')->table('migrations')
        ->where('migration', '2026_12_05_100001_create_audits_table')->exists())->toBeTrue()
        ->and(DB::table('migrations')
            ->where('migration', '2026_12_05_100001_create_audits_table')->exists())->toBeFalse();
});
