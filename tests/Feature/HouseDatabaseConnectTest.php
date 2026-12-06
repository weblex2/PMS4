<?php

use App\Models\House;
use App\Services\HouseDatabase;
use Illuminate\Support\Facades\DB;

it('points the house connection at the house database', function () {
    $house = House::factory()->create();
    $db = app(HouseDatabase::class);
    $db->create($house);

    $db->connect($house);

    expect($db->current())->toBe('pms_test_house_'.$house->id)
        ->and(DB::connection('house')->selectOne('SELECT DATABASE() AS d')->d)
            ->toBe('pms_test_house_'.$house->id);
});

it('leaves the central connection untouched', function () {
    $house = House::factory()->create();
    $db = app(HouseDatabase::class);
    $db->create($house);
    $db->connect($house);

    expect(DB::connection()->selectOne('SELECT DATABASE() AS d')->d)->toBe('pms_test');
});

it('switches between houses', function () {
    $db = app(HouseDatabase::class);
    [$a, $b] = House::factory()->count(2)->create();
    $db->create($a);
    $db->create($b);

    $db->connect($a);
    $db->connect($b);

    expect(DB::connection('house')->selectOne('SELECT DATABASE() AS d')->d)
        ->toBe('pms_test_house_'.$b->id);
});

it('refuses to connect to a missing database', function () {
    $house = House::factory()->create();
    app(HouseDatabase::class)->connect($house);
})->throws(RuntimeException::class);

it('starts every test without a selected house database', function () {
    expect(app(HouseDatabase::class)->current())->toBeNull();
});
