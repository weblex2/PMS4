<?php

namespace App\Models\House;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\UsesHouseConnection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Unit extends Model
{
    use Auditable;
    use UsesHouseConnection;

    protected $fillable = ['room_id', 'kind', 'label', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected $casts = ['room_id' => 'integer', 'is_active' => 'boolean'];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** Buchbar nur, wenn Unit UND Zimmer aktiv sind (Phase 5 nutzt diesen Scope). */
    public function scopeBookable(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true)
            ->whereHas('room', fn (Builder $room) => $room->where('is_active', true));
    }
}
