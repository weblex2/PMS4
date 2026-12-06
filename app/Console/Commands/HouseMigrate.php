<?php

namespace App\Console\Commands;

use App\Models\House;
use App\Services\HouseDatabase;
use Illuminate\Console\Command;
use Throwable;

class HouseMigrate extends Command
{
    protected $signature = 'house:migrate {id? : ID des Hauses; ohne Angabe alle Häuser}';

    protected $description = 'Run house migrations (database/migrations/house) on one or all house databases';

    public function handle(HouseDatabase $houseDatabase): int
    {
        $id = $this->argument('id');

        if ($id === null) {
            $houses = House::query()->orderBy('id')->get();
        } else {
            $house = House::find($id);
            if ($house === null) {
                $this->error("house {$id}: not found");

                return self::FAILURE;
            }
            $houses = collect([$house]);
        }

        $failed = false;

        foreach ($houses as $house) {
            try {
                $houseDatabase->migrate($house);
                $this->info("house {$house->id}: migrated");
            } catch (Throwable $e) {
                $failed = true;
                $this->error("house {$house->id}: ".$e->getMessage());
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
