<?php

namespace Tests\Fixtures;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\UsesHouseConnection;
use Illuminate\Database\Eloquent\Model;

class AuditedThing extends Model
{
    use Auditable, UsesHouseConnection;

    protected $table = 'audited_things';

    protected $guarded = [];

    protected $hidden = ['secret'];
}
