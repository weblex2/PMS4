<?php

use App\Actions\Numbering\AllocateNumber;
use App\Models\House;
use App\Models\NumberSequence;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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

function sequence(array $attributes = []): NumberSequence
{
    return NumberSequence::create($attributes + [
        'key' => 'test', 'house_id' => 0, 'prefix' => '', 'start_value' => 1,
        'digits' => 4, 'reset' => 'never', 'gapless' => false, 'is_active' => true,
    ]);
}

function allocate(NumberSequence $sequence, string $date = '2027-03-01'): string
{
    return app(AllocateNumber::class)->handle($sequence, CarbonImmutable::parse($date));
}

it('ersetzt Jahresplatzhalter und kürzt bei Überlauf nicht', function () {
    expect(allocate(sequence(['prefix' => 'R{YEAR}-'])))->toBe('R2027-0001')
        ->and(allocate(sequence(['key' => 'kurz', 'prefix' => '{YY}/', 'digits' => 2, 'start_value' => 99])))->toBe('27/99')
        ->and(allocate(NumberSequence::resolve('kurz', 0)))->toBe('27/100');
});

it('beginnt jährlich neu und zählt das alte Jahr unabhängig weiter', function () {
    $yearly = sequence(['reset' => 'yearly', 'start_value' => 5]);
    $never = sequence(['key' => 'never']);

    expect(allocate($yearly, '2027-12-31'))->toBe('0005')
        ->and(allocate($yearly, '2028-01-01'))->toBe('0005')
        ->and(allocate($yearly, '2027-12-31'))->toBe('0006')
        ->and(allocate($never, '2027-12-31'))->toBe('0001')
        ->and(allocate($never, '2028-01-01'))->toBe('0002');
});

it('nimmt die Haus-Definition vor der firmenweiten und zählt Häuser getrennt', function () {
    $company = sequence();
    $one = sequence(['house_id' => 1]);
    $two = sequence(['house_id' => 2]);

    expect(NumberSequence::resolve('test', 1)->is($one))->toBeTrue()
        ->and(NumberSequence::resolve('test', 3)->is($company))->toBeTrue()
        ->and([allocate($one), allocate($one), allocate($two)])->toBe(['0001', '0002', '0001']);

    $one->update(['is_active' => false]);
    expect(NumberSequence::resolve('test', 1)->is($company))->toBeTrue();

    $company->update(['is_active' => false]);
    expect(fn () => NumberSequence::resolve('test', 1))->toThrow(ModelNotFoundException::class);
});

it('verlangt für lückenlose Kreise eine offene Transaktion', function () {
    $connection = DB::connectUsing('numbering_probe', config('database.connections.mariadb'), force: true);

    expect(fn () => app(AllocateNumber::class)->handle(sequence(['gapless' => true]), CarbonImmutable::now(), $connection))
        ->toThrow(LogicException::class);
});
