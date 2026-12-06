<?php

namespace App\Models\Concerns;

use App\Models\Audit;

trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function ($model) {
            $model->recordAudit('created', null, $model->auditableValues($model->getAttributes()));
        });

        static::updated(function ($model) {
            $new = $model->auditableValues($model->getChanges());
            if ($new === []) {
                return;
            }
            $old = array_intersect_key($model->auditableValues($model->getOriginal()), $new);
            $model->recordAudit('updated', $old, $new);
        });

        static::deleted(function ($model) {
            $model->recordAudit('deleted', $model->auditableValues($model->getAttributes()), null);
        });
    }

    /** Entfernt versteckte Attribute (Secrets) und updated_at. */
    public function auditableValues(array $values): array
    {
        return array_diff_key($values, array_flip(array_merge($this->getHidden(), ['updated_at'])));
    }

    public function recordAudit(string $event, ?array $old, ?array $new): Audit
    {
        return Audit::record($event, $this, $old, $new);
    }
}
