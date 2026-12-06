<?php

use App\Models\House;
use App\Services\HouseDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function houseHasAudits(House $house): bool
{
    app(HouseDatabase::class)->connect($house);

    return Schema::connection('house')->hasTable('audits');
}

it('migrates a freshly created house database', function () {
    $house = House::factory()->create();
    $db = app(HouseDatabase::class);
    $db->create($house);

    $db->migrate($house);

    expect(houseHasAudits($house))->toBeTrue()
        ->and(Schema::connection('house')->hasTable('migrations'))->toBeTrue();
});

it('is idempotent when migrating twice', function () {
    $house = House::factory()->create();
    $db = app(HouseDatabase::class);
    $db->create($house);

    $db->migrate($house);
    $db->migrate($house);

    expect(houseHasAudits($house))->toBeTrue();
});

it('migrates only the given house via house:migrate {id}', function () {
    [$a, $b] = House::factory()->count(2)->create();
    $db = app(HouseDatabase::class);
    $db->create($a);
    $db->create($b);

    $this->artisan('house:migrate', ['id' => $a->id])->assertSuccessful();

    expect(houseHasAudits($a))->toBeTrue()
        ->and(houseHasAudits($b))->toBeFalse();
});

it('migrates all houses and reports a missing database with exit code 1', function () {
    [$a, $missing, $c] = House::factory()->count(3)->create();
    $db = app(HouseDatabase::class);
    $db->create($a);
    $db->create($c);

    $this->artisan('house:migrate')
        ->expectsOutputToContain("house {$missing->id}:")
        ->assertFailed();

    expect(houseHasAudits($a))->toBeTrue()
        ->and(houseHasAudits($c))->toBeTrue();
});

it('succeeds for all houses when every database exists', function () {
    $house = House::factory()->create();
    app(HouseDatabase::class)->create($house);

    $this->artisan('house:migrate')->assertSuccessful();
});

it('fails for an unknown house id', function () {
    $this->artisan('house:migrate', ['id' => 999999])->assertFailed();
});

it('does not record house migrations in the central migrations table', function () {
    $house = House::factory()->create();
    $db = app(HouseDatabase::class);
    $db->create($house);
    $db->migrate($house);

    expect(DB::table('migrations')
        ->where('migration', '2026_12_05_100001_create_audits_table')->exists())->toBeFalse();
});

it('leaves the central connection untouched after migrate', function () {
    $house = House::factory()->create();
    $db = app(HouseDatabase::class);
    $db->create($house);
    $db->migrate($house);

    expect(DB::connection()->selectOne('SELECT DATABASE() AS d')->d)->toBe('pms_test')
        ->and(DB::connection()->transactionLevel())->toBeGreaterThan(0);
});
