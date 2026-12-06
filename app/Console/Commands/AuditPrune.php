<?php

namespace App\Console\Commands;

use App\Models\House;
use App\Services\HouseDatabase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class AuditPrune extends Command
{
    protected $signature = 'audit:prune';

    protected $description = 'Delete audit entries older than 10 years (central database and every house database)';

    public function handle(HouseDatabase $houseDatabase): int
    {
        $cutoff = now()->subYears(10);

        $central = DB::table('audits')->where('created_at', '<', $cutoff)->delete();
        $this->info("central: {$central} deleted");

        $failed = false;
        foreach (House::query()->orderBy('id')->get() as $house) {
            try {
                $houseDatabase->connect($house);
                $count = DB::connection('house')->table('audits')->where('created_at', '<', $cutoff)->delete();
                $this->info("house {$house->id}: {$count} deleted");
            } catch (Throwable $e) {
                $failed = true;
                $this->error("house {$house->id}: {$e->getMessage()}");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
