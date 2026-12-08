<?php

use App\Actions\Houses\CreateHouse;
use App\Actions\Houses\SetHouseActive;
use App\Actions\Houses\UpdateHouse;
use App\Exceptions\HouseProvisioningFailed;
use App\Models\House;
use App\Models\User;
use App\Services\HouseDatabase;
use Illuminate\Validation\ValidationException;

function houseActor(): User
{
    return User::factory()->admin()->create();
}

function createHouse(array $data = []): House
{
    return app(CreateHouse::class)->handle(houseActor(), array_merge(['name' => 'Alpha'], $data));
}

it('creates a house with defaults', function () {
    $house = createHouse();

    expect($house->exists)->toBeTrue()
        ->and($house->country)->toBe('DE')
        ->and($house->currency)->toBe('EUR')
        ->and($house->timezone)->toBe('Europe/Berlin')
        ->and(substr($house->check_in_time, 0, 5))->toBe('15:00')
        ->and(substr($house->check_out_time, 0, 5))->toBe('11:00')
        ->and($house->is_active)->toBeTrue();
});

it('provisions the database when auto_provision is on', function () {
    config(['pms.auto_provision' => true]);

    $house = createHouse();

    expect(app(HouseDatabase::class)->exists($house))->toBeTrue();
});

it('keeps the house inactive and throws when provisioning fails', function () {
    config(['pms.auto_provision' => true]);
    $prefix = config('pms.house_db_prefix');
    config(['pms.house_db_prefix' => 'Bad-']);

    $thrown = null;
    try {
        createHouse();
    } catch (HouseProvisioningFailed $e) {
        $thrown = $e;
    } finally {
        config(['pms.house_db_prefix' => $prefix]);
    }

    expect($thrown)->not->toBeNull()
        ->and($thrown->house->exists)->toBeTrue()
        ->and($thrown->getPrevious())->toBeInstanceOf(InvalidArgumentException::class)
        ->and(House::query()->findOrFail($thrown->house->id)->is_active)->toBeFalse();
});

it('rejects invalid input', function (array $data, string $key) {
    expect(fn () => createHouse($data))->toThrow(ValidationException::class);

    try {
        createHouse($data);
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($key);
    }
    expect(House::query()->count())->toBe(0);
})->with([
    'name missing' => [['name' => ''], 'name'],
    'name too long' => [['name' => str_repeat('a', 151)], 'name'],
    'vat_id format' => [['vat_id' => 'XX1'], 'vat_id'],
    'country' => [['country' => 'US'], 'country'],
    'currency' => [['currency' => 'USD'], 'currency'],
    'timezone' => [['timezone' => 'Mars/Base'], 'timezone'],
    'check_in_time' => [['check_in_time' => '25:00'], 'check_in_time'],
    'zip too long' => [['zip' => '12345678901'], 'zip'],
]);

it('uppercases the vat id', function () {
    expect(createHouse(['vat_id' => ' de123456789 '])->vat_id)->toBe('DE123456789');
});

it('accepts times with and without seconds', function (string $time) {
    expect(createHouse(['check_in_time' => $time])->exists)->toBeTrue();
})->with(['14:30', '14:30:00']);

it('updates a house with validation', function () {
    $house = createHouse(['vat_id' => 'DE123456789']);

    $updated = app(UpdateHouse::class)->handle(houseActor(), $house, ['city' => 'Berlin']);
    expect($updated->fresh()->city)->toBe('Berlin')
        ->and($updated->fresh()->vat_id)->toBe('DE123456789');

    expect(fn () => app(UpdateHouse::class)->handle(houseActor(), $house, ['vat_id' => 'bad']))
        ->toThrow(ValidationException::class);
    expect($house->fresh()->vat_id)->toBe('DE123456789');
});

it('deactivates without touching the database and reactivates', function () {
    config(['pms.auto_provision' => true]);
    $house = createHouse();

    app(SetHouseActive::class)->handle(houseActor(), $house, false);
    expect($house->fresh()->is_active)->toBeFalse()
        ->and(app(HouseDatabase::class)->exists($house))->toBeTrue();

    app(SetHouseActive::class)->handle(houseActor(), $house, true);
    expect($house->fresh()->is_active)->toBeTrue();
});

it('provisions a missing database on activation', function () {
    $house = createHouse(['is_active' => false]);
    expect(app(HouseDatabase::class)->exists($house))->toBeFalse();

    config(['pms.auto_provision' => true]);
    app(SetHouseActive::class)->handle(houseActor(), $house, true);

    expect(app(HouseDatabase::class)->exists($house))->toBeTrue()
        ->and($house->fresh()->is_active)->toBeTrue();
});

it('only flips the flag on activation when auto_provision is off', function () {
    $house = createHouse(['is_active' => false]);

    app(SetHouseActive::class)->handle(houseActor(), $house, true);

    expect($house->fresh()->is_active)->toBeTrue()
        ->and(app(HouseDatabase::class)->exists($house))->toBeFalse();
});
