<?php

namespace App\Models\House;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\UsesHouseConnection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Room extends Model
{
    use Auditable;
    use UsesHouseConnection;

    protected $fillable = ['number', 'floor', 'room_type_id', 'gender', 'is_active'];

    protected $attributes = ['gender' => 'mixed', 'is_active' => true];

    protected $casts = ['floor' => 'integer', 'room_type_id' => 'integer', 'is_active' => 'boolean'];

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    public function beds(): HasMany
    {
        return $this->units()->where('kind', 'bed');
    }
}
