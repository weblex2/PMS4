<?php

use App\Models\House;
use App\Services\HouseDatabase;
use Illuminate\Support\Facades\DB;

function provisionedHouseForPrune(): House
{
    $house = House::factory()->create();
    $db = app(HouseDatabase::class);
    $db->create($house);
    $db->migrate($house);

    return $house;
}

function pruneTestRow(string $createdAt): array
{
    return [
        'user_id' => null,
        'user_name' => null,
        'event' => 'updated',
        'auditable_type' => 'PruneTest',
        'auditable_id' => 1,
        'old_values' => null,
        'new_values' => null,
        'created_at' => $createdAt,
    ];
}

it('deletes central audit entries older than ten years and keeps younger ones', function () {
    DB::table('audits')->insert([
        pruneTestRow(now()->subYears(10)->subDay()->toDateTimeString()),
        pruneTestRow(now()->subYears(10)->addDay()->toDateTimeString()),
    ]);

    $this->artisan('audit:prune')->assertSuccessful();

    expect(DB::table('audits')->where('auditable_type', 'PruneTest')->count())->toBe(1);
});

it('deletes old audit entries in every house database', function () {
    $houses = [provisionedHouseForPrune(), provisionedHouseForPrune()];
    foreach ($houses as $house) {
        app(HouseDatabase::class)->connect($house);
        DB::connection('house')->table('audits')->insert([
            pruneTestRow(now()->subYears(11)->toDateTimeString()),
            pruneTestRow(now()->subYears(2)->toDateTimeString()),
        ]);
    }

    $this->artisan('audit:prune')->assertSuccessful();

    foreach ($houses as $house) {
        app(HouseDatabase::class)->connect($house);
        expect(DB::connection('house')->table('audits')->where('auditable_type', 'PruneTest')->count())->toBe(1);
    }
});

it('continues with the next house when a house database is missing', function () {
    $missing = House::factory()->create(); // keine DB: auto_provision ist in Tests aus
    $ok = provisionedHouseForPrune();
    app(HouseDatabase::class)->connect($ok);
    DB::connection('house')->table('audits')->insert([
        pruneTestRow(now()->subYears(11)->toDateTimeString()),
    ]);

    $this->artisan('audit:prune')->assertFailed();

    app(HouseDatabase::class)->connect($ok);
    expect(DB::connection('house')->table('audits')->where('auditable_type', 'PruneTest')->count())->toBe(0)
        ->and($missing->exists)->toBeTrue();
});
