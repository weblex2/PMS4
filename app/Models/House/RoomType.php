<?php

namespace App\Models\House;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\UsesHouseConnection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RoomType extends Model
{
    use Auditable;
    use UsesHouseConnection;

    protected $fillable = ['code', 'name_de', 'name_en', 'max_occupancy', 'is_dorm', 'is_active'];

    protected $attributes = ['is_dorm' => false, 'is_active' => true];

    protected $casts = ['max_occupancy' => 'integer', 'is_dorm' => 'boolean', 'is_active' => 'boolean'];

    public function amenities(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class, 'amenity_room_type');
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }
}
