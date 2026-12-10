<?php

use App\Filament\Pages\Translations;
use App\Models\AccessRole;
use App\Models\House;
use App\Models\Language;
use App\Models\Translation;
use App\Models\User;
use App\Support\I18n\Languages;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    app()->setLocale('de');
    Languages::forget();
    Filament::setCurrentPanel('admin');
    $this->admin = User::factory()->admin()->create();
});

const TR_SAVE = '*|pms|profile.actions.save';

/** @return list<string> Schlüssel der aktuell angezeigten Zeilen */
function trPageKeys(Testable $lw): array
{
    return array_keys($lw->instance()->getTableRecords()->items());
}

function trRow(string $locale, string $key = 'profile.actions.save', string $group = 'pms'): ?Translation
{
    return Translation::query()->where(['namespace' => '*', 'group' => $group, 'key' => $key, 'locale' => $locale])->first();
}

it('hides and blocks the page for users without translations.manage', function () {
    $house = House::factory()->create();
    $user = User::factory()->withRoleIn($house, AccessRole::factory()->withPermissions(['users.view'])->create())->create();
    $this->actingAs($user);

    expect(Translations::canAccess())->toBeFalse()
        ->and(Translations::shouldRegisterNavigation())->toBeFalse();
    $this->get('/admin/translations')->assertForbidden();
});

it('opens the page for admins and users with the permission in one house', function () {
    $house = House::factory()->create();
    $translator = User::factory()->withRoleIn($house, AccessRole::factory()->withPermissions(['translations.manage'])->create())->create();

    foreach ([$this->admin, $translator] as $user) {
        $this->actingAs($user)->get('/admin/translations')->assertOk()->assertSee('Übersetzungen');
    }
});

it('shows one editable column per active language', function () {
    Language::query()->create(['code' => 'fr', 'name' => 'Français', 'is_active' => true]);
    Languages::forget();
    $this->actingAs($this->admin);

    Livewire::test(Translations::class)
        ->assertTableColumnExists('locale_de')
        ->assertTableColumnExists('locale_en')
        ->assertTableColumnExists('locale_fr')
        ->assertTableColumnExists('changed');
});

it('searches keys and texts and filters missing translations', function () {
    Language::query()->create(['code' => 'fr', 'name' => 'Français', 'is_active' => true]);
    Languages::forget();
    $this->actingAs($this->admin);

    $lw = Livewire::test(Translations::class)->searchTable('Profil speichern');
    expect(trPageKeys($lw))->toContain(TR_SAVE)->not->toContain('*|pms|nav.houses');

    $lw->filterTable('missing', 'fr');
    expect(trPageKeys($lw))->toContain(TR_SAVE);

    Translation::query()->create(['namespace' => '*', 'group' => 'pms', 'key' => 'profile.actions.save', 'locale' => 'fr', 'value' => 'Enregistrer']);
    $lw = Livewire::test(Translations::class)->searchTable('Profil speichern')->filterTable('missing', 'fr');
    expect(trPageKeys($lw))->not->toContain(TR_SAVE);
});

it('saves an inline change through SaveTranslation and the next page shows it', function () {
    $this->actingAs($this->admin);

    Livewire::test(Translations::class)->searchTable('Profil speichern')
        ->call('updateTableColumnState', 'locale_de', TR_SAVE, 'Profil sichern')
        ->assertNotified(__('pms.translations.notifications.saved'));

    expect(trRow('de')?->value)->toBe('Profil sichern');
    $this->get('/admin/profile')->assertSee('Profil sichern');
});

it('rejects invalid values with a notification and keeps the stored value', function (string $value) {
    $this->actingAs($this->admin);

    Livewire::test(Translations::class)->searchTable(':page – PMS')
        ->call('updateTableColumnState', 'locale_en', '*|pms|meta.title', $value)
        ->assertNotified();

    expect(trRow('en', 'meta.title'))->toBeNull();
})->with(['PMS ohne Platzhalter', '<b>:page</b> – PMS']);

it('resets a language to the file value', function () {
    $this->actingAs($this->admin);
    Translation::query()->create(['namespace' => '*', 'group' => 'pms', 'key' => 'profile.actions.save', 'locale' => 'en', 'value' => 'Store']);

    Livewire::test(Translations::class)->searchTable('Profil speichern')
        ->callAction(TestAction::make('resetToFile')->table(TR_SAVE), ['locale' => 'en'])
        ->assertHasNoFormErrors();

    expect(trRow('en'))->toBeNull();
});
