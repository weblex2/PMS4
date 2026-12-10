<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Zentrale Sprache (I18N-04). Wird nie gelöscht, nur deaktiviert. */
class Language extends Model
{
    use Auditable;

    protected $table = 'languages';

    protected $fillable = ['code', 'name', 'is_active'];

    protected $casts = [
        'is_active' => 'bool',
    ];
}
