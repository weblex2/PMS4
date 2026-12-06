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
