<?php

use App\Models\House;
use App\Services\HouseDatabase;
use Illuminate\Support\Facades\DB;

function schemaExists(string $name): bool
{
    return DB::selectOne('SELECT COUNT(*) AS c FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$name])->c > 0;
}

it('uses the test prefix only', function () {
    expect(config('pms.house_db_prefix'))->toBe('pms_test_house_');
});

it('creates the house database', function () {
    $house = House::factory()->create();

    $name = app(HouseDatabase::class)->create($house);

    expect($name)->toBe('pms_test_house_'.$house->id)
        ->and(schemaExists($name))->toBeTrue()
        ->and(app(HouseDatabase::class)->exists($house))->toBeTrue();
});

it('keeps the test transaction of the default connection intact', function () {
    $house = House::factory()->create();

    app(HouseDatabase::class)->create($house);

    expect(DB::connection()->transactionLevel())->toBeGreaterThan(0)
        ->and(DB::connection()->getPdo()->inTransaction())->toBeTrue();
});

it('uses utf8mb4 collation', function () {
    $house = House::factory()->create();
    $name = app(HouseDatabase::class)->create($house);

    $row = DB::selectOne('SELECT DEFAULT_COLLATION_NAME AS c FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$name]);
    expect($row->c)->toBe('utf8mb4_unicode_ci');
});

it('refuses to create an existing database', function () {
    $house = House::factory()->create();
    app(HouseDatabase::class)->create($house);
    app(HouseDatabase::class)->create($house);
})->throws(RuntimeException::class);

it('refuses names outside the prefix', function () {
    $house = Mockery::mock(House::class)->makePartial();
    $house->shouldReceive('databaseName')->andReturn('pms');
    app(HouseDatabase::class)->create($house);
})->throws(InvalidArgumentException::class);

it('refuses names with forbidden characters', function () {
    $house = Mockery::mock(House::class)->makePartial();
    $house->shouldReceive('databaseName')->andReturn('pms_test_house_1`; DROP DATABASE pms; --');
    app(HouseDatabase::class)->create($house);
})->throws(InvalidArgumentException::class);

it('leaves no test house databases behind from earlier tests', function () {
    $left = DB::select("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE 'pms\\_test\\_house\\_%'");
    expect($left)->toBeEmpty();
});
