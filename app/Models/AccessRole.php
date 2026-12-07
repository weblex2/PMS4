<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\AccessRoleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Rollenvorlage (Tabelle `access_roles`, weil Spatie `roles` belegt). */
class AccessRole extends Model
{
    /** @use HasFactory<AccessRoleFactory> */
    use Auditable, HasFactory;

    protected $table = 'access_roles';

    protected $fillable = ['name'];

    /** @return list<string> */
    public function permissionKeys(): array
    {
        return DB::table('access_role_permissions')
            ->where('role_id', $this->id)
            ->orderBy('permission')
            ->pluck('permission')
            ->all();
    }

    /**
     * @param  'rights'|'assign'  $kind
     * @return list<int>
     */
    public function grantTargetIds(string $kind): array
    {
        return DB::table('access_role_grants')
            ->where('role_id', $this->id)
            ->where('kind', $kind)
            ->orderBy('target_role_id')
            ->pluck('target_role_id')
            ->all();
    }
}
