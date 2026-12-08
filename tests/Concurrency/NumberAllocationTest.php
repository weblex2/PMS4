<?php

use App\Actions\Numbering\AllocateNumber;
use App\Models\NumberSequence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

function startFile(): string
{
    return sys_get_temp_dir().'/pms-numbering-'.bin2hex(random_bytes(6));
}

/** Worker starten und warten, bis er gebootet an der Startbarriere steht. */
function allocationWorker(NumberSequence $sequence, int $count, string $startFile): Process
{
    $process = new Process([PHP_BINARY, __DIR__.'/allocate-worker.php', (string) $sequence->id, (string) $count, $startFile], base_path(), [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'mariadb',
        'DB_DATABASE' => 'pms_test',
        'DB_URL' => '',
        'PMS_HOUSE_DB_PREFIX' => 'pms_test_house_',
        'CACHE_STORE' => 'array',
    ], timeout: 60);
    $process->start();
    $process->waitUntil(fn () => str_contains($process->getOutput(), 'ready'));

    return $process;
}

/** @return list<string> */
function workerNumbers(Process $process): array
{
    $process->wait();
    expect($process->getExitCode())->toBe(0, $process->getErrorOutput().$process->getOutput());

    return array_values(array_diff(explode("\n", trim($process->getOutput())), ['ready']));
}

function nextNumber(NumberSequence $sequence, $connection = null): string
{
    return app(AllocateNumber::class)->handle($sequence, CarbonImmutable::parse('2027-03-01'), $connection);
}

function expectGaplessHundred(NumberSequence $sequence): void
{
    $start = startFile();
    $workers = array_map(fn () => allocationWorker($sequence, 25, $start), range(1, 4));
    touch($start);

    $numbers = array_merge(...array_map(workerNumbers(...), $workers));
    unlink($start);
    sort($numbers);

    expect($numbers)->toBe(array_map(fn (int $n) => sprintf('G-%04d', $n), range(1, 100)));
}

it('blockiert den zweiten Prozess bis zum Commit', function () {
    $sequence = NumberSequence::resolve('guest', 0);
    $start = startFile();
    $worker = allocationWorker($sequence, 1, $start);

    DB::beginTransaction();
    expect(nextNumber($sequence))->toBe('G-0001');

    touch($start);
    sleep(2);
    expect($worker->isRunning())->toBeTrue()
        ->and(trim($worker->getOutput()))->toBe('ready');
    DB::commit();

    expect(workerNumbers($worker))->toBe(['G-0002']);
    unlink($start);
});

it('vergibt parallel ab leerem Zähler eindeutig und lückenlos', function () {
    expectGaplessHundred(NumberSequence::resolve('guest', 0));
});

it('vergibt parallel bei vorhandener Zählerzeile eindeutig und lückenlos', function () {
    $sequence = NumberSequence::resolve('guest', 0);
    DB::table('number_counters')->insert(['number_sequence_id' => $sequence->id, 'period' => 0, 'next_value' => 1]);

    expectGaplessHundred($sequence);
});

it('gibt die Nummer beim Rollback der Haus-Transaktion zurück', function () {
    enterTestHouse($house = readyHouse('Nummernhaus'));
    $sequence = NumberSequence::create([
        'key' => 'invoice', 'house_id' => $house->id, 'prefix' => 'R{YEAR}-', 'reset' => 'yearly', 'gapless' => true,
    ])->refresh();
    $connection = DB::connection('house');

    $connection->beginTransaction();
    expect(nextNumber($sequence, $connection))->toBe('R2027-0001');
    $connection->rollBack();

    expect(DB::table('number_counters')->count())->toBe(0)
        ->and($connection->transaction(fn () => nextNumber($sequence, $connection)))->toBe('R2027-0001')
        ->and($connection->transaction(fn () => nextNumber($sequence, $connection)))->toBe('R2027-0002');
});
