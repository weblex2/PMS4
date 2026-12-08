<?php

namespace App\Models\House;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\UsesHouseConnection;
use App\Support\MasterData\ArticleUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Article extends Model
{
    use Auditable;
    use UsesHouseConnection;

    protected $fillable = ['name_de', 'name_en', 'article_group_id', 'unit', 'tax_rate_id', 'revenue_account', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected $casts = ['article_group_id' => 'integer', 'tax_rate_id' => 'integer', 'unit' => ArticleUnit::class, 'is_active' => 'boolean'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(ArticleGroup::class, 'article_group_id');
    }

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    /** Name in der Sprache des Benutzers. */
    public function localizedName(): string
    {
        return app()->getLocale() === 'en' ? $this->name_en : $this->name_de;
    }
}
