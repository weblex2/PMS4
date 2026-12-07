<?php

it('provides the profile strings in german and english', function () {
    $de = [
        'pms.profile.heading' => 'Profil',
        'pms.profile.sections.profile' => 'Profil',
        'pms.profile.sections.two_factor' => 'Zwei-Faktor-Authentifizierung',
        'pms.profile.fields.name' => 'Nachname',
        'pms.profile.fields.email' => 'E-Mail-Adresse',
        'pms.profile.fields.language' => 'Sprache',
        'pms.profile.fields.password' => 'Passwort',
        'pms.profile.fields.password_confirmation' => 'Passwort wiederholen',
        'pms.profile.helpers.language' => 'Gilt sofort nach „Profil speichern“.',
        'pms.profile.helpers.password' => 'Leer lassen, um das Passwort nicht zu ändern.',
        'pms.profile.actions.save' => 'Profil speichern',
        'pms.profile.notifications.saved.title' => 'Profil gespeichert',
        'pms.profile.notifications.two_factor_enabled.title' => 'Zwei-Faktor-Authentifizierung eingeschaltet',
        'pms.profile.two_factor.description' => 'Optional. Schützt Ihr Konto zusätzlich mit einem Code aus einer Authenticator-App.',
        'pms.profile.two_factor.status_off' => 'Ausgeschaltet',
        'pms.profile.two_factor.status_on' => 'Eingeschaltet',
        'pms.profile.two_factor.setup.action' => '2FA einrichten',
        'pms.profile.two_factor.setup.heading' => 'Authenticator-App einrichten',
        'pms.profile.two_factor.setup.steps' => 'Scannen Sie den QR-Code mit Ihrer Authenticator-App und geben Sie den angezeigten Code ein.',
        'pms.profile.two_factor.setup.code' => 'Bestätigungscode',
        'pms.profile.two_factor.setup.confirm' => 'Code bestätigen',
        'pms.profile.two_factor.recovery.heading' => 'Wiederherstellungscodes',
        'pms.profile.two_factor.recovery.body' => 'Bewahren Sie diese Codes sicher auf. Jeder Code kann einmal verwendet werden, falls Sie keinen Zugriff auf Ihre App haben.',
        'pms.profile.two_factor.recovery.copy' => 'Codes kopieren',
        'pms.profile.two_factor.disable.action' => '2FA ausschalten',
        'pms.profile.two_factor.disable.heading' => 'Zwei-Faktor-Authentifizierung ausschalten',
        'pms.profile.two_factor.disable.body' => 'Ihr Konto ist danach nur noch durch das Passwort geschützt.',
        'pms.profile.two_factor.disable.confirm' => '2FA ausschalten',
        'pms.profile.two_factor.disable.cancel' => '2FA eingeschaltet lassen',
    ];
    $en = [
        'pms.profile.heading' => 'Profile',
        'pms.profile.sections.profile' => 'Profile',
        'pms.profile.sections.two_factor' => 'Two-factor authentication',
        'pms.profile.fields.name' => 'Last name',
        'pms.profile.fields.email' => 'Email address',
        'pms.profile.fields.language' => 'Language',
        'pms.profile.fields.password' => 'Password',
        'pms.profile.fields.password_confirmation' => 'Repeat password',
        'pms.profile.helpers.language' => 'Applies immediately after “Save profile”.',
        'pms.profile.helpers.password' => 'Leave empty to keep the current password.',
        'pms.profile.actions.save' => 'Save profile',
        'pms.profile.notifications.saved.title' => 'Profile saved',
        'pms.profile.notifications.two_factor_enabled.title' => 'Two-factor authentication turned on',
        'pms.profile.two_factor.description' => 'Optional. Protects your account with an additional code from an authenticator app.',
        'pms.profile.two_factor.status_off' => 'Off',
        'pms.profile.two_factor.status_on' => 'On',
        'pms.profile.two_factor.setup.action' => 'Set up 2FA',
        'pms.profile.two_factor.setup.heading' => 'Set up authenticator app',
        'pms.profile.two_factor.setup.steps' => 'Scan the QR code with your authenticator app and enter the code it shows.',
        'pms.profile.two_factor.setup.code' => 'Confirmation code',
        'pms.profile.two_factor.setup.confirm' => 'Confirm code',
        'pms.profile.two_factor.recovery.heading' => 'Recovery codes',
        'pms.profile.two_factor.recovery.body' => 'Keep these codes safe. Each code can be used once if you lose access to your app.',
        'pms.profile.two_factor.recovery.copy' => 'Copy codes',
        'pms.profile.two_factor.disable.action' => 'Turn off 2FA',
        'pms.profile.two_factor.disable.heading' => 'Turn off two-factor authentication',
        'pms.profile.two_factor.disable.body' => 'Your account will then be protected by your password only.',
        'pms.profile.two_factor.disable.confirm' => 'Turn off 2FA',
        'pms.profile.two_factor.disable.cancel' => 'Keep 2FA on',
    ];

    foreach ($de as $key => $value) {
        expect(trans($key, [], 'de'))->toBe($value, "de: {$key}");
    }
    foreach ($en as $key => $value) {
        expect(trans($key, [], 'en'))->toBe($value, "en: {$key}");
    }
});

it('keeps the earlier groups', function () {
    expect(trans('pms.nav.houses', [], 'de'))->toBe('Häuser')
        ->and(trans('pms.meta.title', [], 'en'))->toBe(':page – PMS');
});
