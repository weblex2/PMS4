<?php

use App\Models\House;
use Illuminate\Support\Facades\DB;

it('belegt Gast und Debitor einmal firmenweit vor', function () {
    expect(DB::table('number_sequences')->where('house_id', 0)->orderBy('key')->pluck('key')->all())
        ->toBe(['debtor', 'guest']);
});

it('legt je Haus Rechnung, Storno und Reservierung ohne Dubletten an', function () {
    $house = House::factory()->create();
    $migration = require database_path('migrations/2026_12_08_400003_seed_number_sequences.php');

    $migration->up();
    $migration->up();

    $rows = DB::table('number_sequences')->where('house_id', $house->id)->orderBy('key')->get();

    expect($rows->pluck('key')->all())->toBe(['invoice', 'reservation', 'storno'])
        ->and($rows->pluck('prefix')->all())->toBe(['R{YEAR}-', 'RES-', 'S{YEAR}-'])
        ->and($rows->pluck('reset')->all())->toBe(['yearly', 'never', 'yearly'])
        ->and($rows->pluck('gapless')->all())->toBe([1, 0, 1])
        ->and($rows->pluck('digits')->unique()->all())->toBe([4])
        ->and(DB::table('number_sequences')->where('house_id', 0)->count())->toBe(2);
});
