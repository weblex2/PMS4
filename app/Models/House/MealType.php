<?php

namespace App\Models\House;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\UsesHouseConnection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class MealType extends Model
{
    use Auditable;
    use UsesHouseConnection;

    protected $fillable = ['code', 'name_de', 'name_en', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected $casts = ['is_active' => 'boolean'];

    /** Bausteine, z. B. Halbpension = Frühstück + Abend. */
    public function components(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'meal_type_components', 'meal_type_id', 'component_id');
    }

    /** Name in der Sprache des Benutzers. */
    public function localizedName(): string
    {
        return app()->getLocale() === 'en' ? $this->name_en : $this->name_de;
    }
}
