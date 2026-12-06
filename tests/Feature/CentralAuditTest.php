<?php

use App\Models\Audit;
use App\Models\House;
use App\Models\User;
use App\Services\HouseDatabase;
use Illuminate\Support\Facades\DB;

function centralAudits(string $type)
{
    return DB::table('audits')->where('auditable_type', $type)->orderBy('id');
}

it('audits house creation by the acting admin', function () {
    $admin = User::factory()->create();
    $this->actingAs($admin);

    $house = House::factory()->create();

    $row = centralAudits(House::class)->where('auditable_id', $house->id)->first();
    expect($row->event)->toBe('created')->and($row->user_id)->toBe($admin->id);
});

it('audits house rename with old and new name', function () {
    $house = House::factory()->create(['name' => 'Alt']);
    $house->update(['name' => 'Neu']);

    $row = centralAudits(House::class)->where('event', 'updated')->first();
    expect(json_decode($row->old_values, true))->toBe(['name' => 'Alt'])
        ->and(json_decode($row->new_values, true))->toBe(['name' => 'Neu']);
});

it('audits user name changes', function () {
    $user = User::factory()->create(['name' => 'Eins']);
    $user->update(['name' => 'Zwei']);

    $row = centralAudits(User::class)->where('event', 'updated')->first();
    expect(json_decode($row->new_values, true))->toBe(['name' => 'Zwei']);
});

it('never logs the password and writes nothing for password-only changes', function () {
    $user = User::factory()->create();
    $user->update(['password' => 'neues-passwort-123']);

    expect(centralAudits(User::class)->where('event', 'updated')->count())->toBe(0);
    foreach (DB::table('audits')->get() as $row) {
        expect($row->new_values.$row->old_values)->not->toContain('password')->not->toContain('remember_token');
    }
});

it('writes no entry for remember_token-only changes', function () {
    $user = User::factory()->create();
    $user->setRememberToken('abc');
    $user->save();

    expect(centralAudits(User::class)->where('event', 'updated')->count())->toBe(0);
});

it('keeps house database audits untouched', function () {
    $house = House::factory()->create();
    $db = app(HouseDatabase::class);
    $db->create($house);
    $db->migrate($house);

    $house->update(['name' => 'Anders']);

    expect(DB::connection('house')->table('audits')->count())->toBe(0)
        ->and(Audit::query()->where('auditable_type', House::class)->count())->toBeGreaterThan(0);
});
