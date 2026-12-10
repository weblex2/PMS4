<?php

use App\Mcp\Servers\PmsServer;
use App\Mcp\Tools\I18n\ListLanguages;
use App\Mcp\Tools\I18n\ListTranslations;
use App\Mcp\Tools\I18n\ResetTranslation;
use App\Mcp\Tools\I18n\SaveLanguage;
use App\Mcp\Tools\I18n\SetTranslation;
use App\Models\AccessRole;
use App\Models\House;
use App\Models\Language;
use App\Models\Translation;
use App\Models\User;
use App\Support\I18n\Languages;

beforeEach(function () {
    app()->setLocale('de');
    Languages::forget();
    $house = House::factory()->create();
    $this->admin = User::factory()->admin()->create();
    $this->translator = User::factory()->withRoleIn($house, AccessRole::factory()->withPermissions(['translations.manage'])->create())->create();
    $this->plain = User::factory()->withRoleIn($house, AccessRole::factory()->withPermissions(['users.view'])->create())->create();
});

function i18nTool(User $user, string $tool, array $arguments = [])
{
    return PmsServer::actingAs($user)->tool($tool, $arguments);
}

it('lists, sets and resets texts for admins and translators', function (string $who) {
    $actor = $this->{$who};

    i18nTool($actor, ListTranslations::class, ['search' => 'nav.houses'])->assertOk()->assertSee('Häuser');
    i18nTool($actor, SetTranslation::class, ['group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de', 'value' => 'Objekte'])
        ->assertOk()->assertSee('Objekte');

    expect(Translation::query()->where('key', 'nav.houses')->value('value'))->toBe('Objekte');
    i18nTool($actor, ListTranslations::class, ['search' => 'nav.houses'])->assertOk()->assertSee(['Objekte', '"status":"db"']);

    i18nTool($actor, ResetTranslation::class, ['namespace' => '*', 'group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de'])->assertOk();
    expect(Translation::query()->count())->toBe(0);
})->with(['admin', 'translator']);

it('forbids every writing and listing tool without the right', function () {
    $en = Language::query()->where('code', 'en')->value('id');

    i18nTool($this->plain, ListTranslations::class)->assertHasErrors();
    i18nTool($this->plain, SetTranslation::class, ['group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de', 'value' => 'X'])->assertHasErrors();
    i18nTool($this->plain, ResetTranslation::class, ['group' => 'pms', 'key' => 'nav.houses', 'locale' => 'de'])->assertHasErrors();
    i18nTool($this->plain, SaveLanguage::class, ['code' => 'fr', 'name' => 'Français'])->assertHasErrors();
    i18nTool($this->plain, SaveLanguage::class, ['id' => $en, 'name' => 'X'])->assertHasErrors();

    expect(Translation::query()->count())->toBe(0)
        ->and(Language::query()->pluck('name', 'code')->all())->toBe(['de' => 'Deutsch', 'en' => 'English']);
});

it('rejects a value without the placeholder', function () {
    i18nTool($this->admin, SetTranslation::class, ['group' => 'validation', 'key' => 'required', 'locale' => 'de', 'value' => 'Pflichtfeld'])
        ->assertHasErrors([':attribute']);

    expect(Translation::query()->count())->toBe(0);
});

it('lists languages for every active user', function () {
    i18nTool($this->plain, ListLanguages::class)->assertOk()->assertSee(['Deutsch', 'English']);
});

it('creates and changes languages, only the sent fields', function () {
    i18nTool($this->translator, SaveLanguage::class, ['code' => 'fr', 'name' => 'Francais', 'is_active' => false])->assertOk();
    $fr = Language::query()->where('code', 'fr')->firstOrFail();

    i18nTool($this->translator, SaveLanguage::class, ['id' => $fr->id, 'name' => 'Français'])->assertOk()->assertSee('Français');

    expect($fr->refresh()->only(['name', 'is_active']))->toBe(['name' => 'Français', 'is_active' => false]);
});
