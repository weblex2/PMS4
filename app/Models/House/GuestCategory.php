<?php

namespace App\Models\House;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\UsesHouseConnection;
use Illuminate\Database\Eloquent\Model;

class GuestCategory extends Model
{
    use Auditable;
    use UsesHouseConnection;

    protected $fillable = ['name_de', 'name_en', 'age_from', 'age_to', 'is_companion', 'is_active'];

    protected $attributes = ['is_companion' => false, 'is_active' => true];

    protected $casts = ['age_from' => 'integer', 'age_to' => 'integer', 'is_companion' => 'boolean', 'is_active' => 'boolean'];

    /** Name in der Sprache des Benutzers. */
    public function localizedName(): string
    {
        return app()->getLocale() === 'en' ? $this->name_en : $this->name_de;
    }
}
