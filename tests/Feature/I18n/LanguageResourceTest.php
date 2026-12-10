<?php

use App\Filament\Resources\Languages\LanguageResource;
use App\Filament\Resources\Languages\Pages\CreateLanguage;
use App\Filament\Resources\Languages\Pages\EditLanguage;
use App\Filament\Resources\Languages\Pages\ListLanguages;
use App\Models\AccessRole;
use App\Models\House;
use App\Models\Language;
use App\Models\User;
use App\Support\I18n\Languages;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    app()->setLocale('de');
    Languages::forget();
    Filament::setCurrentPanel('admin');
    $this->admin = User::factory()->admin()->create();
});

it('hides and blocks the languages for users without translations.manage', function () {
    $house = House::factory()->create();
    $user = User::factory()->withRoleIn($house, AccessRole::factory()->withPermissions(['users.view'])->create())->create();
    $this->actingAs($user);

    expect(LanguageResource::canViewAny())->toBeFalse()
        ->and(LanguageResource::canCreate())->toBeFalse()
        ->and(LanguageResource::canEdit(Language::query()->first()))->toBeFalse()
        ->and(LanguageResource::shouldRegisterNavigation())->toBeFalse();

    $this->get('/admin/languages')->assertForbidden();
    $this->get('/admin/languages/create')->assertForbidden();
});

it('opens the languages for admins and users with the permission in one house', function () {
    $house = House::factory()->create();
    $translator = User::factory()->withRoleIn($house, AccessRole::factory()->withPermissions(['translations.manage'])->create())->create();

    foreach ([$this->admin, $translator] as $user) {
        $this->actingAs($user)->get('/admin/languages')->assertOk()->assertSee('English');
        expect(LanguageResource::canDelete(Language::query()->first()))->toBeFalse();
    }
});

it('creates a language through SaveLanguage and returns to the list', function () {
    $this->actingAs($this->admin);

    Livewire::test(CreateLanguage::class)
        ->fillForm(['code' => 'fr', 'name' => 'Français'])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(LanguageResource::getUrl('index'));

    expect(Language::query()->where('code', 'fr')->value('is_active'))->toBeTrue()
        ->and(Languages::activeCodes())->toBe(['de', 'en', 'fr']);
});

it('shows action validation errors at the field', function () {
    $this->actingAs($this->admin);

    Livewire::test(CreateLanguage::class)
        ->fillForm(['code' => 'FR', 'name' => 'Français'])
        ->call('create')
        ->assertHasFormErrors(['code'])
        ->assertSee('Bitte einen Sprachcode wie');
});

it('keeps the code read-only and refuses to deactivate german', function () {
    $this->actingAs($this->admin);
    $de = Language::query()->where('code', 'de')->first();

    Livewire::test(EditLanguage::class, ['record' => $de->getKey()])
        ->assertFormFieldIsDisabled('code')
        ->fillForm(['is_active' => false])
        ->call('save')
        ->assertHasFormErrors(['is_active']);

    expect($de->fresh()->is_active)->toBeTrue();
});

it('toggles a language from the table', function () {
    $this->actingAs($this->admin);
    $en = Language::query()->where('code', 'en')->first();

    Livewire::test(ListLanguages::class)
        ->callAction(TestAction::make('toggleActive')->table($en));

    expect($en->fresh()->is_active)->toBeFalse()
        ->and(Languages::activeCodes())->toBe(['de']);
});
