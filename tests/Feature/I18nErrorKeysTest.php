<?php

it('provides the error page strings in german and english', function () {
    $de = [
        'pms.errors.403.heading' => 'Kein Zugriff',
        'pms.errors.403.body' => 'Ihr Konto ist deaktiviert oder Sie haben keine Berechtigung für diese Seite. Wenden Sie sich an einen Administrator.',
        'pms.errors.403.button' => 'Abmelden',
        'pms.errors.404.heading' => 'Seite nicht gefunden',
        'pms.errors.404.body' => 'Die angeforderte Seite existiert nicht oder wurde verschoben.',
        'pms.errors.404.button' => 'Zum Dashboard',
        'pms.errors.419.heading' => 'Sitzung abgelaufen',
        'pms.errors.419.body' => 'Ihre Sitzung ist abgelaufen. Bitte laden Sie die Seite neu und melden Sie sich bei Bedarf erneut an.',
        'pms.errors.419.button' => 'Zur Anmeldung',
    ];
    $en = [
        'pms.errors.403.heading' => 'No access',
        'pms.errors.403.body' => 'Your account is deactivated or you do not have permission for this page. Contact an administrator.',
        'pms.errors.403.button' => 'Sign out',
        'pms.errors.404.heading' => 'Page not found',
        'pms.errors.404.body' => 'The requested page does not exist or has been moved.',
        'pms.errors.404.button' => 'Go to dashboard',
        'pms.errors.419.heading' => 'Session expired',
        'pms.errors.419.body' => 'Your session has expired. Please reload the page and sign in again if necessary.',
        'pms.errors.419.button' => 'Go to sign in',
    ];

    foreach ($de as $key => $value) {
        expect(trans($key, [], 'de'))->toBe($value, "de: {$key}");
    }
    foreach ($en as $key => $value) {
        expect(trans($key, [], 'en'))->toBe($value, "en: {$key}");
    }
});

it('keeps the earlier groups', function () {
    expect(trans('pms.switcher.menu_heading', [], 'de'))->toBe('Haus wählen')
        ->and(trans('pms.profile.heading', [], 'en'))->toBe('Profile');
});
