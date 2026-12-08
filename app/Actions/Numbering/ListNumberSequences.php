<?php

namespace App\Actions\Numbering;

use App\Models\NumberSequence;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class ListNumberSequences
{
    /** @return Builder<NumberSequence> */
    public function query(User $actor): Builder
    {
        NumberingGate::authorize($actor);

        return NumberSequence::query();
    }
}
