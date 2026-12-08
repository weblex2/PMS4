<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function houseRows(string $table)
{
    return DB::connection('house')->table($table);
}

it('creates all master data tables with their columns', function () {
    enterTestHouse(readyHouse('Schema'));
    $schema = Schema::connection('house');
    $stamped = [
        'amenities' => ['name_de', 'name_en', 'is_active'],
        'room_types' => ['code', 'name_de', 'name_en', 'max_occupancy', 'is_dorm', 'is_active'],
        'rooms' => ['number', 'floor', 'room_type_id', 'gender', 'is_active'],
        'units' => ['room_id', 'kind', 'label', 'is_active'],
        'unit_blocks' => ['unit_id', 'kind', 'starts_on', 'ends_on', 'reason'],
        'tax_rates' => ['name', 'is_active'],
        'tax_rate_values' => ['tax_rate_id', 'valid_from', 'rate'],
        'meal_types' => ['code', 'name_de', 'name_en', 'is_active'],
        'guest_categories' => ['name_de', 'name_en', 'age_from', 'age_to', 'is_companion', 'is_active'],
        'article_groups' => ['name_de', 'name_en', 'is_active'],
        'articles' => ['name_de', 'name_en', 'article_group_id', 'unit', 'tax_rate_id', 'revenue_account', 'is_active'],
    ];

    foreach ($stamped as $table => $columns) {
        expect($schema->hasColumns($table, ['id', 'created_at', 'updated_at', ...$columns]))->toBeTrue($table);
    }

    expect($schema->getColumnListing('amenity_room_type'))->toEqualCanonicalizing(['room_type_id', 'amenity_id'])
        ->and($schema->getColumnListing('meal_type_components'))->toEqualCanonicalizing(['meal_type_id', 'component_id']);
});

it('seeds tax rates, meal types, guest categories and article groups', function () {
    enterTestHouse(readyHouse('Seeds'));

    $rates = houseRows('tax_rates')
        ->join('tax_rate_values', 'tax_rate_values.tax_rate_id', '=', 'tax_rates.id')
        ->orderBy('rate')->get(['name', 'rate', 'valid_from'])
        ->map(fn ($r) => [$r->name, $r->rate, $r->valid_from])->all();

    expect($rates)->toBe([
        ['0 %', '0.00', '2021-01-01'],
        ['7 %', '7.00', '2021-01-01'],
        ['19 %', '19.00', '2021-01-01'],
    ]);

    expect(houseRows('meal_types')->orderBy('id')->pluck('name_de', 'code')->all())->toBe([
        'BF' => 'Frühstück', 'LP' => 'Lunchpaket', 'LU' => 'Mittag',
        'DI' => 'Abend', 'HB' => 'Halbpension', 'FB' => 'Vollpension',
    ]);

    $components = fn (string $code) => houseRows('meal_type_components')
        ->join('meal_types as meal', 'meal.id', '=', 'meal_type_components.meal_type_id')
        ->join('meal_types as part', 'part.id', '=', 'meal_type_components.component_id')
        ->where('meal.code', $code)->orderBy('part.id')->pluck('part.code')->all();

    expect($components('HB'))->toBe(['BF', 'DI'])
        ->and($components('FB'))->toBe(['BF', 'LU', 'DI'])
        ->and(houseRows('meal_type_components')->count())->toBe(5);

    expect(houseRows('guest_categories')->orderBy('id')->pluck('is_companion', 'name_de')->all())
        ->toEqual(['Schüler' => 0, 'Lehrer' => 1, 'Begleiter' => 1, 'Erwachsene' => 0, 'Familie' => 0])
        ->and(houseRows('guest_categories')->whereNotNull('age_from')->orWhereNotNull('age_to')->count())->toBe(0)
        ->and(houseRows('article_groups')->orderBy('id')->pluck('name_de')->all())->toBe(['Logis', 'Verpflegung', 'Extras'])
        ->and(houseRows('amenities')->count())->toBe(0)
        ->and(houseRows('room_types')->count())->toBe(0);

    foreach (['meal_types', 'guest_categories', 'article_groups'] as $table) {
        expect(houseRows($table)->where('name_en', '')->count())->toBe(0);
    }
});

it('does not restore deleted start values on a second migration', function () {
    $house = readyHouse('Rerun');
    enterTestHouse($house);
    houseRows('guest_categories')->where('name_de', 'Familie')->delete();

    $this->artisan('house:migrate', ['id' => $house->id])->assertSuccessful();
    enterTestHouse($house);

    expect(houseRows('guest_categories')->count())->toBe(4)
        ->and(houseRows('tax_rate_values')->count())->toBe(3);
});
