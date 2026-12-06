<?php

use App\Models\House;
use App\Services\HouseDatabase;
use Illuminate\Support\Facades\Schema;

it('provisions the house database on create when auto_provision is on', function () {
    config(['pms.auto_provision' => true]);

    $house = House::factory()->create();
    $db = app(HouseDatabase::class);

    expect($db->exists($house))->toBeTrue();
    $db->connect($house);
    expect($db->current())->toBe('pms_test_house_'.$house->id)
        ->and(Schema::connection('house')->hasTable('audits'))->toBeTrue();
});

it('creates no database when auto_provision is off', function () {
    expect(config('pms.auto_provision'))->toBeFalse();

    $house = House::factory()->create();

    expect(app(HouseDatabase::class)->exists($house))->toBeFalse();
});

it('propagates provisioning failures but keeps the house row', function () {
    config(['pms.auto_provision' => true]);
    // HouseDatabase ist final (nicht mockbar): echter Fehler über ungültigen Präfix (Injection-Schranke).
    $prefix = config('pms.house_db_prefix');
    config(['pms.house_db_prefix' => 'Bad-']);

    $thrown = null;
    try {
        House::factory()->create();
    } catch (InvalidArgumentException $e) {
        $thrown = $e;
    } finally {
        config(['pms.house_db_prefix' => $prefix]);
    }

    expect($thrown)->not->toBeNull()
        ->and(House::query()->count())->toBe(1);
});
