<?php

use App\Actions\I18n\ListTranslations;
use App\Actions\I18n\ResetTranslation;
use App\Actions\I18n\SaveTranslation;
use App\Models\Audit;
use App\Models\Language;
use App\Models\Translation;
use App\Models\User;
use App\Support\I18n\TranslationCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    app()->setLocale('de');
    $this->admin = User::factory()->admin()->create();
});

function trEntry(array $entries, string $ns, string $group, string $key): ?array
{
    return Arr::first($entries, fn ($e) => $e['namespace'] === $ns && $e['group'] === $group && $e['key'] === $key);
}

function trSave(User $actor, array $data): ?Translation
{
    return app(SaveTranslation::class)->handle($actor, $data);
}

function trAudits(Translation|int $row): array
{
    return Audit::query()->where('auditable_type', (new Translation)->getMorphClass())
        ->where('auditable_id', $row instanceof Translation ? $row->id : $row)
        ->orderBy('id')->pluck('event')->all();
}

it('lists every leaf key of pms, validation and filament-panels overrides as file', function () {
    $entries = TranslationCatalog::entries(['de', 'en']);

    $expected = [];
    foreach (Arr::dot(require lang_path('de/pms.php')) as $key => $value) {
        if (is_string($value)) {
            $expected[] = "*|pms|{$key}";
        }
    }
    foreach (Arr::dot(require lang_path('de/validation.php')) as $key => $value) {
        if (is_string($value)) {
            $expected[] = "*|validation|{$key}";
        }
    }
    foreach (Arr::dot(require lang_path('vendor/filament-panels/de/auth/pages/login.php')) as $key => $value) {
        if (is_string($value)) {
            $expected[] = "filament-panels|auth/pages/login|{$key}";
        }
    }
    $have = array_map(fn ($e) => "{$e['namespace']}|{$e['group']}|{$e['key']}", $entries);

    expect(array_diff($expected, $have))->toBe([]);

    $houses = trEntry($entries, '*', 'pms', 'nav.houses');
    expect($houses['values']['de'])->toBe(['file' => 'Häuser', 'db' => null, 'effective' => 'Häuser', 'status' => 'file']);
});

it('marks saved values as db and keeps the file value', function () {
    trSave($this->admin, ['group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de', 'value' => 'Objekte']);

    $e = trEntry(TranslationCatalog::entries(['de']), '*', 'pms', 'nav.houses');

    expect($e['values']['de'])->toBe(['file' => 'Häuser', 'db' => 'Objekte', 'effective' => 'Objekte', 'status' => 'db']);
});

it('unions keys that exist only in one file language', function () {
    $dir = storage_path('framework/testing/lang-'.uniqid());
    File::ensureDirectoryExists("{$dir}/de");
    File::ensureDirectoryExists("{$dir}/en");
    File::put("{$dir}/de/demo.php", "<?php return ['a' => 'A-de'];");
    File::put("{$dir}/en/demo.php", "<?php return ['a' => 'A-en', 'only_en' => 'Only'];");
    $old = lang_path();
    app()->useLangPath($dir);

    try {
        $e = trEntry(TranslationCatalog::entries(['de', 'en']), '*', 'demo', 'only_en');
        expect($e['values']['de']['status'])->toBe('missing')
            ->and($e['values']['en']['status'])->toBe('file')
            ->and(TranslationCatalog::exists('*', 'demo', 'only_en'))->toBeTrue()
            ->and(TranslationCatalog::fileValue('*', 'demo', 'only_en', 'de'))->toBeNull();
    } finally {
        app()->useLangPath($old);
        File::deleteDirectory($dir);
    }
});

it('filters missing language and searches keys and values', function () {
    Language::create(['code' => 'fr', 'name' => 'Français', 'is_active' => true]);
    trSave($this->admin, ['group' => 'pms', 'key' => 'nav.rooms', 'locale' => 'fr', 'value' => 'Chambres']);
    $list = app(ListTranslations::class);

    $missing = $list->handle($this->admin, ['missing' => 'fr']);
    expect(trEntry($missing, '*', 'pms', 'nav.rooms'))->toBeNull()
        ->and(trEntry($missing, '*', 'pms', 'nav.houses')['values']['fr']['status'])->toBe('missing');

    $byValue = $list->handle($this->admin, ['search' => 'cHAMBRES']);
    $byKey = $list->handle($this->admin, ['search' => 'NAV.HOUSES']);
    expect(array_column($byValue, 'key'))->toContain('nav.rooms')
        ->and(array_column($byKey, 'key'))->toContain('nav.houses')
        ->and(count($byKey))->toBeLessThan(10);
});

it('rejects unknown keys, broken placeholders, html, plural mismatch, unknown locale and long values', function (array $data) {
    trSave($this->admin, array_merge(['group' => 'pms', 'key' => 'dashboard.greeting', 'locale' => 'de'], $data));
})->with([
    'unknown key' => [['key' => 'does.not.exist', 'value' => 'x']],
    'missing placeholder' => [['value' => 'Hallo!']],
    'extra placeholder' => [['value' => 'Hallo :name und :other']],
    'html' => [['value' => 'Hallo <b>:name</b>']],
    'plural' => [['value' => 'Hallo :name|Hallo alle :name']],
    'unknown locale' => [['locale' => 'xx', 'value' => 'Hallo :name']],
    'too long' => [['value' => ':name '.str_repeat('x', 2000)]],
])->throws(ValidationException::class);

it('explains a broken placeholder in the current language', function () {
    try {
        trSave($this->admin, ['group' => 'pms', 'key' => 'dashboard.greeting', 'locale' => 'de', 'value' => 'Hallo!']);
        $this->fail('no exception');
    } catch (ValidationException $e) {
        expect($e->errors()['value'][0])->toBe(__('pms.translations.errors.placeholders', ['placeholders' => ':name']));
    }
});

it('creates and updates one row with audit and shows it immediately', function () {
    expect(__('pms.nav.houses'))->toBe('Häuser');

    $row = trSave($this->admin, ['group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de', 'value' => 'Objekte']);
    expect(__('pms.nav.houses'))->toBe('Objekte');

    $again = trSave($this->admin, ['namespace' => '*', 'group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de', 'value' => 'Betriebe']);
    expect($again->id)->toBe($row->id)
        ->and(Translation::query()->count())->toBe(1)
        ->and(__('pms.nav.houses'))->toBe('Betriebe')
        ->and(trAudits($row))->toBe(['created', 'updated']);
});

it('removes the row on empty value and on reset, then shows the file value', function () {
    $row = trSave($this->admin, ['group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de', 'value' => 'Objekte']);

    expect(trSave($this->admin, ['group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de', 'value' => '  ']))->toBeNull()
        ->and(Translation::query()->count())->toBe(0)
        ->and(__('pms.nav.houses'))->toBe('Häuser')
        ->and(trAudits($row))->toBe(['created', 'deleted']);

    $vendor = trSave($this->admin, ['namespace' => 'filament-panels', 'group' => 'auth/pages/login', 'key' => 'heading', 'locale' => 'de', 'value' => 'Einloggen']);
    expect(__('filament-panels::auth/pages/login.heading'))->toBe('Einloggen');

    app(ResetTranslation::class)->handle($this->admin, ['namespace' => 'filament-panels', 'group' => 'auth/pages/login', 'key' => 'heading', 'locale' => 'de']);
    expect(__('filament-panels::auth/pages/login.heading'))->toBe('Anmelden')
        ->and(trAudits($vendor))->toBe(['created', 'deleted']);

    app(ResetTranslation::class)->handle($this->admin, ['group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de']);
});

it('forbids all three actions without the permission and changes nothing', function () {
    $row = trSave($this->admin, ['group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de', 'value' => 'Objekte']);
    $user = User::factory()->create();
    $calls = [
        fn () => app(ListTranslations::class)->handle($user),
        fn () => trSave($user, ['group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de', 'value' => 'X']),
        fn () => app(ResetTranslation::class)->handle($user, ['group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de']),
    ];

    foreach ($calls as $call) {
        expect($call)->toThrow(AuthorizationException::class);
    }
    expect($row->fresh()->value)->toBe('Objekte')->and(Translation::query()->count())->toBe(1);
});
