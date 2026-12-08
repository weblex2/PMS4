<?php

namespace App\Actions\Numbering;

use App\Models\NumberSequence;
use Carbon\CarbonInterface;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Vergibt die nächste Nummer eines Kreises. Interner Baustein ohne Rechteprüfung.
 *
 * Mit $on läuft die Vergabe in der Transaktion dieser Verbindung (z. B. house),
 * damit ein Rollback die Nummer zurückgibt (D-08).
 */
class AllocateNumber
{
    public function handle(NumberSequence $s, CarbonInterface $documentDate, ?Connection $on = null): string
    {
        $on ??= DB::connection();

        if ($s->gapless && $on->transactionLevel() === 0) {
            throw new LogicException('Gapless numbers require an open transaction.');
        }

        $table = $this->counterTable();
        $period = $s->reset === 'yearly' ? $documentDate->year : 0;

        $value = $on->transaction(function () use ($on, $table, $s, $period) {
            // Upsert statt INSERT IGNORE: sperrt die Zeile sofort exklusiv, sonst Deadlock beim Hochstufen.
            $on->statement(
                "INSERT INTO {$table} (number_sequence_id, period, next_value) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE number_sequence_id = number_sequence_id",
                [$s->id, $period, $s->start_value],
            );

            $row = $on->table($table)
                ->where('number_sequence_id', $s->id)
                ->where('period', $period)
                ->lockForUpdate()
                ->first();

            $on->table($table)->where('id', $row->id)->update(['next_value' => $row->next_value + 1]);

            return $row->next_value;
        }, 5);

        $prefix = strtr($s->prefix, ['{YEAR}' => $documentDate->format('Y'), '{YY}' => $documentDate->format('y')]);

        return $prefix.str_pad((string) $value, $s->digits, '0', STR_PAD_LEFT);
    }

    /** Zähler liegen zentral, daher immer mit der Zentral-DB qualifiziert. */
    private function counterTable(): string
    {
        $database = (string) config('database.connections.'.config('database.default').'.database');

        if (preg_match('/^[A-Za-z0-9_]+$/', $database) !== 1) {
            throw new LogicException('Invalid central database name.');
        }

        return $database.'.number_counters';
    }
}
