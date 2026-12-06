<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Append-only Audit-Eintrag. Unveränderlichkeit auf Anwendungsebene (T-08-02);
 * Aufbewahrungs-Prune löscht ausschließlich über den Query Builder.
 */
class Audit extends Model
{
    const UPDATED_AT = null;

    protected $table = 'audits';

    protected $fillable = [
        'user_id', 'user_name', 'event', 'auditable_type', 'auditable_id',
        'old_values', 'new_values', 'created_at',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Audit entries are immutable.');
        });
        static::deleting(function () {
            throw new LogicException('Audit entries are immutable.');
        });
    }

    public static function record(string $event, Model $model, ?array $old, ?array $new): self
    {
        $audit = new static;
        $audit->setConnection($model->getConnectionName());
        $audit->fill([
            'user_id' => auth()->id(),
            'user_name' => auth()->user()?->name,
            'event' => $event,
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'old_values' => $old,
            'new_values' => $new,
        ]);
        $audit->save();

        return $audit;
    }
}
