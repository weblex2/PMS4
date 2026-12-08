<?php

namespace App\Actions\Numbering;

use App\Models\NumberSequence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Löschen nur, solange keine Nummer vergeben wurde (D-20). */
final class DeleteNumberSequence
{
    public function handle(User $actor, int $id): void
    {
        NumberingGate::authorize($actor);

        DB::transaction(function () use ($id) {
            // Die Zeilensperre hält die erste Vergabe auf (Fremdschlüssel in number_counters).
            $sequence = NumberSequence::query()->lockForUpdate()->findOrFail($id);

            if ($sequence->hasIssuedNumbers()) {
                throw ValidationException::withMessages(['id' => __('pms.number_sequence.errors.issued_delete')]);
            }

            $sequence->delete();
        }, 3);
    }
}
