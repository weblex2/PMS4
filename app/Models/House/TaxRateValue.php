<?php

namespace App\Models\House;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\UsesHouseConnection;
use Illuminate\Database\Eloquent\Model;

/** Geschrieben wird nur über SetTaxRateValue und DeleteTaxRateValue. */
class TaxRateValue extends Model
{
    use Auditable;
    use UsesHouseConnection;

    protected $fillable = ['tax_rate_id', 'valid_from', 'rate'];

    protected $casts = ['tax_rate_id' => 'integer', 'valid_from' => 'date:Y-m-d', 'rate' => 'decimal:2'];
}
