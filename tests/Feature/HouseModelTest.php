<?php

use App\Models\House;

it('creates a house with defaults', function () {
    $house = House::create(['name' => 'Hostel Mitte']);
    $house->refresh();

    expect($house->currency)->toBe('EUR')
        ->and($house->timezone)->toBe('Europe/Berlin')
        ->and($house->country)->toBe('DE')
        ->and($house->check_in_time)->toBe('15:00:00')
        ->and($house->check_out_time)->toBe('11:00:00')
        ->and($house->is_active)->toBeTrue();
});

it('stores master data via factory', function () {
    $house = House::factory()->create(['vat_id' => 'DE123456789']);

    expect(House::find($house->id)->vat_id)->toBe('DE123456789')
        ->and($house->name)->not->toBeEmpty();
});

it('builds the database name from prefix and id', function () {
    $house = House::factory()->create();

    expect($house->databaseName())->toBe('pms_test_house_'.$house->id);
});

it('throws when database name is requested before saving', function () {
    (new House(['name' => 'X']))->databaseName();
})->throws(LogicException::class);
