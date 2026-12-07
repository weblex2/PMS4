<?php

use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\Pages\Login;
use Livewire\Livewire;

const MFA_P = 'filament-panels::auth/multi-factor/app/';

/** vendorKey => pms-Schlüssel (Kopplung Override <-> pms.profile.two_factor.*) */
function mfaPmsMap(): array
{
    return [
        MFA_P.'actions/set-up.label' => 'pms.profile.two_factor.setup.action',
        MFA_P.'actions/set-up.modal.heading' => 'pms.profile.two_factor.setup.heading',
        MFA_P.'actions/set-up.modal.content.qr_code.instruction' => 'pms.profile.two_factor.setup.steps',
        MFA_P.'actions/set-up.modal.form.code.label' => 'pms.profile.two_factor.setup.code',
        MFA_P.'actions/set-up.modal.actions.submit.label' => 'pms.profile.two_factor.setup.confirm',
        MFA_P.'actions/set-up.notifications.enabled.title' => 'pms.profile.notifications.two_factor_enabled.title',
        MFA_P.'actions/set-up.modal.content.recovery_codes.instruction' => 'pms.profile.two_factor.recovery.body',
        MFA_P.'actions/regenerate-recovery-codes.show_new_recovery_codes.modal.heading' => 'pms.profile.two_factor.recovery.heading',
        'filament-panels::auth/multi-factor/recovery-codes-modal-content.actions.copy.label' => 'pms.profile.two_factor.recovery.copy',
        MFA_P.'actions/disable.label' => 'pms.profile.two_factor.disable.action',
        MFA_P.'actions/disable.modal.heading' => 'pms.profile.two_factor.disable.heading',
        MFA_P.'actions/disable.modal.description' => 'pms.profile.two_factor.disable.body',
        MFA_P.'actions/disable.modal.actions.submit.label' => 'pms.profile.two_factor.disable.confirm',
        MFA_P.'provider.management_schema.actions.messages.enabled' => 'pms.profile.two_factor.status_on',
        MFA_P.'provider.management_schema.actions.messages.disabled' => 'pms.profile.two_factor.status_off',
        MFA_P.'provider.management_schema.actions.below_content' => 'pms.profile.two_factor.description',
    ];
}

/** vendorKey => [de, en] laut UI-SPEC S2 */
function mfaChallengeMap(): array
{
    return [
        'filament-panels::auth/pages/login.multi_factor.heading' => ['Anmeldung bestätigen', 'Confirm sign-in'],
        'filament-panels::auth/pages/login.multi_factor.subheading' => ['Geben Sie den 6-stelligen Code aus Ihrer Authenticator-App ein.', 'Enter the 6-digit code from your authenticator app.'],
        'filament-panels::auth/pages/login.multi_factor.form.actions.authenticate.label' => ['Code bestätigen', 'Confirm code'],
        MFA_P.'provider.login_form.code.label' => ['Bestätigungscode', 'Confirmation code'],
        MFA_P.'provider.login_form.code.validation_attribute' => ['Bestätigungscode', 'Confirmation code'],
        MFA_P.'provider.login_form.code.actions.use_recovery_code.label' => ['Stattdessen Wiederherstellungscode verwenden', 'Use a recovery code instead'],
        MFA_P.'provider.login_form.recovery_code.label' => ['Wiederherstellungscode', 'Recovery code'],
        MFA_P.'provider.login_form.recovery_code.validation_attribute' => ['Wiederherstellungscode', 'Recovery code'],
        MFA_P.'provider.login_form.code.messages.invalid' => [
            'Der Code ist ungültig oder abgelaufen. Prüfen Sie die Uhrzeit Ihres Geräts und versuchen Sie es erneut.',
            'The code is invalid or has expired. Check the time on your device and try again.',
        ],
    ];
}

it('keeps Filament 2FA overrides in sync with pms.profile.two_factor', function (string $locale) {
    foreach (mfaPmsMap() as $vendorKey => $pmsKey) {
        expect(trans($vendorKey, [], $locale))
            ->toBe(trans($pmsKey, [], $locale), "$vendorKey <> $pmsKey ($locale)");
    }
})->with(['de', 'en']);

it('uses the UI-SPEC challenge texts', function (string $locale, int $idx) {
    foreach (mfaChallengeMap() as $vendorKey => $values) {
        expect(trans($vendorKey, [], $locale))->toBe($values[$idx], "$vendorKey ($locale)");
    }
})->with([['de', 0], ['en', 1]]);

it('shows the UI-SPEC error for a wrong 2FA code', function () {
    app()->setLocale('de');
    $provider = AppAuthentication::make()->recoverable();
    $user = User::factory()->create();
    $provider->saveSecret($user, $provider->generateSecret());
    $provider->saveRecoveryCodes($user, ['rec-code-1']);

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'password'])
        ->call('authenticate')
        ->set('data.multiFactor.app.code', '000000')
        ->call('authenticate')
        ->assertHasErrors(['data.multiFactor.app.code'])
        ->assertSee('Der Code ist ungültig oder abgelaufen. Prüfen Sie die Uhrzeit Ihres Geräts und versuchen Sie es erneut.');
});
