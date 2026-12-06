<?php

use App\Models\Audit;
use App\Models\House;
use App\Models\User;
use App\Services\HouseDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\AuditedThing;

beforeEach(function () {
    $house = House::factory()->create();
    $db = app(HouseDatabase::class);
    $db->create($house);
    $db->migrate($house);
    Schema::connection('house')->create('audited_things', function ($t) {
        $t->id();
        $t->string('name');
        $t->string('secret')->nullable();
        $t->timestamps();
    });
    $this->centralBefore = DB::table('audits')->count();
});

function houseAudits()
{
    return DB::connection('house')->table('audits')->orderBy('id');
}

it('audits create with user, type and without hidden values', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $this->centralBefore = DB::table('audits')->count();

    AuditedThing::create(['name' => 'A', 'secret' => 'x']);

    $row = houseAudits()->first();
    expect($row->event)->toBe('created')
        ->and($row->user_id)->toBe($user->id)
        ->and($row->user_name)->toBe($user->name)
        ->and($row->auditable_type)->toBe(AuditedThing::class)
        ->and($row->old_values)->toBeNull();
    $new = json_decode($row->new_values, true);
    expect($new)->toHaveKey('name')->not->toHaveKey('secret')->not->toHaveKey('updated_at');
});

it('writes nothing to the central audits table for house models', function () {
    $before = DB::table('audits')->count();
    AuditedThing::create(['name' => 'A']);

    expect(DB::table('audits')->count())->toBe($before)
        ->and(houseAudits()->count())->toBe(1);
});

it('audits updates with old and new values', function () {
    $thing = AuditedThing::create(['name' => 'A']);
    $thing->update(['name' => 'B']);

    $row = houseAudits()->where('event', 'updated')->first();
    expect(json_decode($row->old_values, true))->toBe(['name' => 'A'])
        ->and(json_decode($row->new_values, true))->toBe(['name' => 'B']);
});

it('writes no entry when only a hidden attribute changes', function () {
    $thing = AuditedThing::create(['name' => 'A', 'secret' => 'x']);
    $thing->update(['secret' => 'y']);

    expect(houseAudits()->where('event', 'updated')->count())->toBe(0);
});

it('audits delete with old values and no new values', function () {
    $thing = AuditedThing::create(['name' => 'A', 'secret' => 'x']);
    $thing->delete();

    $row = houseAudits()->where('event', 'deleted')->first();
    $old = json_decode($row->old_values, true);
    expect($old)->toHaveKey('name')->not->toHaveKey('secret')
        ->and($row->new_values)->toBeNull();
});

it('records null user when not authenticated', function () {
    AuditedThing::create(['name' => 'A']);

    $row = houseAudits()->first();
    expect($row->user_id)->toBeNull()->and($row->user_name)->toBeNull();
});

it('refuses to update an audit entry', function () {
    AuditedThing::create(['name' => 'A']);
    $audit = Audit::on('house')->first();

    expect(fn () => $audit->update(['event' => 'x']))->toThrow(LogicException::class);
    expect(houseAudits()->first()->event)->toBe('created');
});

it('refuses to delete an audit entry', function () {
    AuditedThing::create(['name' => 'A']);
    $audit = Audit::on('house')->first();

    expect(fn () => $audit->delete())->toThrow(LogicException::class);
    expect(houseAudits()->count())->toBe(1);
});

it('records custom events via recordAudit', function () {
    $thing = AuditedThing::create(['name' => 'A']);
    $thing->recordAudit('roles_synced', ['a'], ['b']);

    $row = houseAudits()->where('event', 'roles_synced')->first();
    expect(json_decode($row->old_values, true))->toBe(['a'])
        ->and(json_decode($row->new_values, true))->toBe(['b']);
});
