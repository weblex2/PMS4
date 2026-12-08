<?php

namespace App\Models\House;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\UsesHouseConnection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sperre im halboffenen Zeitraum [starts_on, ends_on): am Enddatum ist die Unit wieder frei (D-21). */
class UnitBlock extends Model
{
    use Auditable;
    use UsesHouseConnection;

    protected $fillable = ['unit_id', 'kind', 'starts_on', 'ends_on', 'reason'];

    protected $casts = ['unit_id' => 'integer', 'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** Sperren, die mindestens eine Nacht aus [from, to) treffen (Phase 5 nutzt diesen Scope). */
    public function scopeOverlapping(Builder $query, string $from, string $to): void
    {
        $query->where($query->qualifyColumn('starts_on'), '<', $to)
            ->where($query->qualifyColumn('ends_on'), '>', $from);
    }
}
