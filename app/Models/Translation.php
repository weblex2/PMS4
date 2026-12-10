<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Zentraler Übersetzungs-Override (I18N-03), überlagert lang/-Dateien.
 * `group` und `key` sind SQL-Schlüsselwörter: nur Query Builder, kein Roh-SQL.
 */
class Translation extends Model
{
    use Auditable;

    protected $table = 'translations';

    protected $fillable = ['namespace', 'group', 'key', 'locale', 'value'];
}
