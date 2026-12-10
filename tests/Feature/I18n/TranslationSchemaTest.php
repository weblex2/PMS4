<?php

use App\Models\Language;
use App\Models\Translation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('creates languages with de and en active', function () {
    expect(Schema::hasColumns('languages', ['code', 'name', 'is_active', 'created_at', 'updated_at']))->toBeTrue();

    $rows = DB::table('languages')->orderBy('code')->get(['code', 'name', 'is_active']);

    expect($rows->pluck('code')->all())->toBe(['de', 'en'])
        ->and($rows->pluck('name')->all())->toBe(['Deutsch', 'English'])
        ->and($rows->every(fn ($r) => (int) $r->is_active === 1))->toBeTrue();
});

it('keeps language codes unique', function () {
    DB::table('languages')->insert(['code' => 'de', 'name' => 'Doppelt', 'is_active' => true]);
})->throws(QueryException::class);

it('creates translations with namespace default and unique key', function () {
    expect(Schema::hasColumns('translations', ['namespace', 'group', 'key', 'locale', 'value', 'created_at', 'updated_at']))->toBeTrue();

    DB::table('translations')->insert(['group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de', 'value' => 'Häuser']);

    expect(DB::table('translations')->value('namespace'))->toBe('*');

    DB::table('translations')->insert(['group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de', 'value' => 'Doppelt']);
})->throws(QueryException::class);

it('allows the same key in another locale or namespace', function () {
    DB::table('translations')->insert([
        ['namespace' => '*', 'group' => 'pms', 'key' => 'a.b', 'locale' => 'de', 'value' => 'x'],
        ['namespace' => '*', 'group' => 'pms', 'key' => 'a.b', 'locale' => 'en', 'value' => 'x'],
        ['namespace' => 'filament', 'group' => 'pms', 'key' => 'a.b', 'locale' => 'de', 'value' => 'x'],
    ]);

    expect(DB::table('translations')->count())->toBe(3);
});

it('fits the longest file key into the key column', function () {
    $longest = collect(['pms', 'validation'])
        ->flatMap(fn ($group) => array_keys(Arr::dot(require lang_path("de/{$group}.php"))))
        ->map(fn ($key) => strlen($key))
        ->max();

    expect($longest)->toBeLessThanOrEqual(191);
});

function translationAudits(string $type)
{
    return DB::table('audits')->where('auditable_type', $type)->orderBy('id');
}

it('audits translation create, update and delete centrally', function () {
    $t = Translation::create(['group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de', 'value' => 'Häuser']);
    $t->update(['value' => 'Objekte']);
    $t->delete();

    $rows = translationAudits(Translation::class)->where('auditable_id', $t->id)->get();

    expect($rows->pluck('event')->all())->toBe(['created', 'updated', 'deleted'])
        ->and(json_decode($rows[1]->old_values, true))->toBe(['value' => 'Häuser'])
        ->and(json_decode($rows[1]->new_values, true))->toBe(['value' => 'Objekte'])
        ->and(json_decode($rows[2]->old_values, true)['key'])->toBe('nav.houses');
});

it('audits language changes centrally', function () {
    $en = Language::where('code', 'en')->firstOrFail();
    $en->update(['is_active' => false]);

    $row = translationAudits(Language::class)->where('event', 'updated')->first();

    expect($en->fresh()->is_active)->toBeFalse()
        ->and(json_decode($row->old_values, true))->toBe(['is_active' => true])
        ->and(json_decode($row->new_values, true))->toBe(['is_active' => false]);
});
