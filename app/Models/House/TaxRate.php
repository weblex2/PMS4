<?php

namespace App\Models\House;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\UsesHouseConnection;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaxRate extends Model
{
    use Auditable;
    use UsesHouseConnection;

    protected $fillable = ['name', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected $casts = ['is_active' => 'boolean'];

    public function values(): HasMany
    {
        return $this->hasMany(TaxRateValue::class);
    }

    /** Am Datum geltender Satz als Dezimalstring; vor dem ersten Wert null. */
    public function rateOn(CarbonInterface $date): ?string
    {
        return $this->values()->where('valid_from', '<=', $date->toDateString())->orderByDesc('valid_from')->first()?->rate;
    }
}
