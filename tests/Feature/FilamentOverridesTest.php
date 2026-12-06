<?php

use App\Models\User;
use Filament\Auth\Pages\Login;
use Livewire\Livewire;

it('shows Anmelden heading on the login page', function () {
    $this->get('/admin/login')->assertOk()
        ->assertSee('Anmelden')
        ->assertDontSee('Melden Sie sich an.');
});

it('overrides login strings in de and en', function () {
    expect(trans('filament-panels::auth/pages/login.heading', [], 'en'))->toBe('Sign in')
        ->and(trans('filament-panels::auth/pages/login.heading', [], 'de'))->toBe('Anmelden')
        ->and(trans('filament-panels::auth/pages/login.messages.failed', [], 'de'))
        ->toBe('E-Mail-Adresse oder Passwort ist falsch. Wenden Sie sich bei Bedarf an einen Administrator.')
        ->and(trans('filament-panels::auth/pages/login.messages.failed', [], 'en'))
        ->toBe('The email address or password is incorrect. Contact an administrator if needed.')
        ->and(trans('filament-panels::auth/pages/login.notifications.throttled.title', [], 'de').' '
            .trans('filament-panels::auth/pages/login.notifications.throttled.body', ['seconds' => 5], 'de'))
        ->toBe('Zu viele Anmeldeversuche. Bitte versuchen Sie es in 5 Sekunden erneut.')
        ->and(trans('filament-panels::auth/pages/login.notifications.throttled.title', [], 'en').' '
            .trans('filament-panels::auth/pages/login.notifications.throttled.body', ['seconds' => 5], 'en'))
        ->toBe('Too many sign-in attempts. Please try again in 5 seconds.');
});

it('keeps logout and password reveal labels per UI-SPEC', function () {
    expect(trans('filament-panels::layout.actions.logout.label', [], 'en'))->toBe('Sign out')
        ->and(trans('filament-panels::layout.actions.logout.label', [], 'de'))->toBe('Abmelden')
        ->and(trans('filament-forms::components.text_input.actions.show_password.label', [], 'de'))->toBe('Passwort anzeigen')
        ->and(trans('filament-forms::components.text_input.actions.show_password.label', [], 'en'))->toBe('Show password');
});

it('shows the uniform failed message for wrong password', function () {
    $user = User::factory()->create();

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'falsch'])
        ->call('authenticate')
        ->assertHasErrors(['data.email'])
        ->assertSee('E-Mail-Adresse oder Passwort ist falsch. Wenden Sie sich bei Bedarf an einen Administrator.');
});
