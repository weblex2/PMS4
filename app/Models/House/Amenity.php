<?php

namespace App\Models\House;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\UsesHouseConnection;
use Illuminate\Database\Eloquent\Model;

class Amenity extends Model
{
    use Auditable;
    use UsesHouseConnection;

    protected $fillable = ['name_de', 'name_en', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected $casts = ['is_active' => 'boolean'];
}
