<?php

use App\Filament\Pages\Auth\EditProfile;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
});

afterEach(function () {
    app()->setLocale('de');
});

it('renders the profile in english for an en user', function () {
    $user = User::factory()->create(['locale' => 'en']);

    $this->actingAs($user)->get('/admin/profile')
        ->assertOk()
        ->assertSee('Save profile')
        ->assertSee('lang="en"', false);
});

it('renders the profile in german for a de user and uses the page title format', function () {
    $user = User::factory()->create(['locale' => 'de']);

    $this->actingAs($user)->get('/admin/profile')
        ->assertOk()
        ->assertSee('Profil speichern')
        ->assertSee('lang="de"', false)
        ->assertSee('Profil – PMS');
});

it('keeps the login page german after an en user logs out', function () {
    $user = User::factory()->create(['locale' => 'en']);

    $this->actingAs($user)->get('/admin/profile')->assertOk();
    app()->setLocale('de');
    auth()->logout();

    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('Anmelden')
        ->assertSee('lang="de"', false);
});

it('saves the chosen language, switches immediately and notifies in the new language', function () {
    $user = User::factory()->create(['locale' => 'de']);
    $this->actingAs($user);

    Livewire::test(EditProfile::class)
        ->fillForm(['locale' => 'en'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Profile saved');

    expect($user->fresh()->locale)->toBe('en');

    app()->setLocale('de');
    $this->get('/admin/profile')->assertSee('Save profile');
});

it('rejects an invalid language', function () {
    $user = User::factory()->create(['locale' => 'de']);
    $this->actingAs($user);

    Livewire::test(EditProfile::class)
        ->fillForm(['locale' => 'fr'])
        ->call('save')
        ->assertHasFormErrors(['locale'])
        ->assertSee('Bitte wählen Sie eine gültige Sprache aus.');

    expect($user->fresh()->locale)->toBe('de');
});

it('falls back to german for an unknown stored locale', function () {
    $user = User::factory()->create();
    DB::table('users')->where('id', $user->id)->update(['locale' => 'xx']);

    $this->actingAs($user->fresh())->get('/admin/profile')->assertOk();

    expect(app()->getLocale())->toBe('de');
});

it('registers SetLocale as persistent livewire middleware', function () {
    expect(Livewire::getPersistentMiddleware())->toContain(SetLocale::class);
});

function addFrench(): void
{
    \App\Models\Language::query()->create(['code' => 'fr', 'name' => 'Français', 'is_active' => true]);
    \App\Support\I18n\Languages::forget();
}

it('offers and saves an active new language in the profile (D-02)', function () {
    addFrench();
    $user = User::factory()->create(['locale' => 'de']);
    $this->actingAs($user);

    Livewire::test(EditProfile::class)
        ->assertFormFieldExists('locale', fn ($field) => array_key_exists('fr', $field->getOptions()))
        ->fillForm(['locale' => 'fr'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($user->fresh()->locale)->toBe('fr');
});

it('renders an active new language with db overrides and german fallback', function () {
    addFrench();
    \App\Models\Translation::query()->create(['namespace' => '*', 'group' => 'pms', 'key' => 'profile.actions.save', 'locale' => 'fr', 'value' => 'Enregistrer le profil']);
    app('translator')->setLoaded([]);
    $user = User::factory()->create(['locale' => 'fr']);

    $this->actingAs($user)->get('/admin/profile')
        ->assertOk()
        ->assertSee('lang="fr"', false)
        ->assertSee('Enregistrer le profil')
        ->assertSee('Profil – PMS');
});

it('falls back to german and rejects a deactivated language', function () {
    addFrench();
    $user = User::factory()->create(['locale' => 'fr']);
    \App\Models\Language::query()->where('code', 'fr')->update(['is_active' => false]);
    \App\Support\I18n\Languages::forget();

    $this->actingAs($user->fresh())->get('/admin/profile')->assertOk()->assertSee('lang="de"', false);

    Livewire::test(EditProfile::class)
        ->fillForm(['locale' => 'fr'])
        ->call('save')
        ->assertHasFormErrors(['locale']);
});

it('uses exactly the active codes in user rules and mcp schemas', function () {
    addFrench();
    $schema = fn (string $tool) => app($tool)->toArray()['inputSchema']['properties']['locale']['enum'];

    expect(validator(['locale' => 'fr'], ['locale' => \App\Actions\Users\UserRules::forCreate()['locale']])->passes())->toBeTrue()
        ->and(validator(['locale' => 'es'], ['locale' => \App\Actions\Users\UserRules::forCreate()['locale']])->passes())->toBeFalse()
        ->and($schema(\App\Mcp\Tools\Users\CreateUser::class))->toBe(['de', 'en', 'fr'])
        ->and($schema(\App\Mcp\Tools\Users\UpdateUser::class))->toBe(['de', 'en', 'fr']);
});

it('offers active languages in the user form', function () {
    addFrench();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(\App\Filament\Resources\Users\Pages\CreateUser::class)
        ->assertFormFieldExists('locale', fn ($field) => array_keys($field->getOptions()) === ['de', 'en', 'fr']);
});
