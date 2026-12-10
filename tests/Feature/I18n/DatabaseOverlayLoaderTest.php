<?php

use App\Models\Translation;
use App\Support\I18n\DatabaseOverlayLoader;
use App\Support\I18n\TranslationOverrides;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    TranslationOverrides::resetWarning();
    app()->setLocale('de');
});

function overlay(): TranslationOverrides
{
    return app(TranslationOverrides::class);
}

it('decorates the translation loader', function () {
    expect(app('translator')->getLoader())->toBeInstanceOf(DatabaseOverlayLoader::class);
});

it('lets a database value beat the file value and falls back after delete', function () {
    expect(__('pms.nav.houses'))->toBe('Häuser');

    $t = Translation::create(['group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de', 'value' => 'Objekte']);
    overlay()->forget('de');
    expect(__('pms.nav.houses'))->toBe('Objekte');

    $t->delete();
    overlay()->forget('de');
    expect(__('pms.nav.houses'))->toBe('Häuser');
});

it('keeps the cached value until forget is called', function () {
    expect(__('pms.nav.rooms'))->toBe('Zimmer');

    Translation::create(['group' => 'pms', 'key' => 'nav.rooms', 'locale' => 'de', 'value' => 'Räume']);
    app('translator')->setLoaded([]);
    expect(__('pms.nav.rooms'))->toBe('Zimmer');

    overlay()->forget('de');
    expect(__('pms.nav.rooms'))->toBe('Räume');
});

it('overrides vendor namespace overrides', function () {
    expect(__('filament-panels::auth/pages/login.heading'))->toBe('Anmelden');

    Translation::create(['namespace' => 'filament-panels', 'group' => 'auth/pages/login', 'key' => 'heading', 'locale' => 'de', 'value' => 'Einloggen']);
    overlay()->forget('de');

    expect(__('filament-panels::auth/pages/login.heading'))->toBe('Einloggen');
});

it('replaces placeholders in database values', function () {
    Translation::create(['group' => 'pms', 'key' => 'dashboard.greeting', 'locale' => 'de', 'value' => 'Servus, :name!']);
    overlay()->forget('de');

    expect(__('pms.dashboard.greeting', ['name' => 'Alex']))->toBe('Servus, Alex!');
});

it('shows translated keys for a new language and german for the rest', function () {
    Translation::create(['group' => 'pms', 'key' => 'nav.rooms', 'locale' => 'fr', 'value' => 'Chambres']);
    overlay()->forget('fr');
    app()->setLocale('fr');

    expect(__('pms.nav.rooms'))->toBe('Chambres')
        ->and(__('pms.nav.houses'))->toBe('Häuser');
});

it('merges json keys flat without undot', function () {
    Translation::create(['namespace' => '*', 'group' => '*', 'key' => 'A sentence. With dot.', 'locale' => 'de', 'value' => 'Ein Satz.']);
    overlay()->forget('de');

    expect(__('A sentence. With dot.'))->toBe('Ein Satz.');
});

it('falls back to files without exception when the database fails', function () {
    Log::spy();

    app()->forgetInstance('translator');
    app()->forgetInstance('translation.loader');
    app()->instance(TranslationOverrides::class, new class extends TranslationOverrides
    {
        protected function fetch(string $locale): array
        {
            throw new QueryException('mariadb', 'select 1', [], new RuntimeException('down'));
        }
    });

    expect(app('translator')->getLoader())->toBeInstanceOf(DatabaseOverlayLoader::class)
        ->and(__('pms.nav.houses'))->toBe('Häuser')
        ->and(__('filament-panels::auth/pages/login.heading'))->toBe('Anmelden');

    app()->setLocale('en');
    __('pms.nav.houses');

    Log::shouldHaveReceived('warning')->once();
});

it('ignores locales that do not match the pattern', function () {
    expect(overlay()->forLocale('../x'))->toBe([]);
});

it('passes namespaces and json paths to the inner loader', function () {
    $loader = app('translator')->getLoader();
    $loader->addNamespace('overlaytest', '/tmp/overlaytest');
    $loader->addJsonPath('/tmp/overlaytest-json');

    expect($loader->namespaces())->toHaveKey('overlaytest', '/tmp/overlaytest');
});
