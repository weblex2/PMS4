<?php

use App\Actions\Houses\ProvisionHouseDatabase;
use App\Models\House;
use App\Services\HouseDatabase;
use Illuminate\Support\Facades\Schema;

function provisionedAudits(House $house): bool
{
    app(HouseDatabase::class)->connect($house);

    return Schema::connection('house')->hasTable('audits');
}

it('creates and migrates a missing house database', function () {
    $house = House::factory()->create();

    app(ProvisionHouseDatabase::class)->handle($house);

    expect(app(HouseDatabase::class)->exists($house))->toBeTrue()
        ->and(provisionedAudits($house))->toBeTrue();
});

it('is idempotent', function () {
    $house = House::factory()->create();
    $action = app(ProvisionHouseDatabase::class);

    $action->handle($house);
    $action->handle($house);

    expect(provisionedAudits($house))->toBeTrue();
});

it('migrates an existing but unmigrated database', function () {
    $house = House::factory()->create();
    app(HouseDatabase::class)->create($house);

    app(ProvisionHouseDatabase::class)->handle($house);

    expect(provisionedAudits($house))->toBeTrue();
});
