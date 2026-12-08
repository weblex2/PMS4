<?php

// Zweiter Prozess für NumberAllocationTest: <sequence_id> <anzahl> <startdatei>

use App\Actions\Numbering\AllocateNumber;
use App\Models\NumberSequence;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->selectOne('SELECT DATABASE() AS d')->d !== 'pms_test') {
    fwrite(STDERR, "Abbruch: Worker nur gegen pms_test.\n");
    exit(1);
}

[, $id, $count, $startFile] = $argv;
$sequence = NumberSequence::findOrFail($id);

echo "ready\n";
$deadline = microtime(true) + 30;
while (! file_exists($startFile)) {
    if (microtime(true) > $deadline) {
        exit(1);
    }
    usleep(1000);
}

for ($i = 0; $i < (int) $count; $i++) {
    echo app(AllocateNumber::class)->handle($sequence, CarbonImmutable::parse('2027-03-01'))."\n";
}
