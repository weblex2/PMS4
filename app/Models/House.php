<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\HouseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use LogicException;

class House extends Model
{
    /** @use HasFactory<HouseFactory> */
    use Auditable, HasFactory;

    protected $fillable = [
        'name', 'street', 'zip', 'city', 'country', 'tax_number', 'vat_id',
        'logo_path', 'currency', 'timezone', 'check_in_time', 'check_out_time',
        'is_active',
    ];

    protected $casts = ['is_active' => 'boolean'];

    public function databaseName(): string
    {
        if (! $this->exists || $this->id === null) {
            throw new LogicException('House has no id yet.');
        }

        return config('pms.house_db_prefix').$this->id;
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }
}
