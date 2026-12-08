<?php

namespace App\Models\House;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\UsesHouseConnection;
use Illuminate\Database\Eloquent\Model;

class ArticleGroup extends Model
{
    use Auditable;
    use UsesHouseConnection;

    protected $fillable = ['name_de', 'name_en', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected $casts = ['is_active' => 'boolean'];

    /** Name in der Sprache des Benutzers. */
    public function localizedName(): string
    {
        return app()->getLocale() === 'en' ? $this->name_en : $this->name_de;
    }
}
