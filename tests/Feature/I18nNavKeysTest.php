<?php

it('provides the nav, common, locale and meta strings in german and english', function () {
    $de = [
        'pms.nav.dashboard' => 'Dashboard',
        'pms.nav.group.administration' => 'Verwaltung',
        'pms.nav.houses' => 'Häuser',
        'pms.nav.users' => 'Benutzer',
        'pms.common.back_to_list' => 'Zurück zur Liste',
        'pms.common.active' => 'Aktiv',
        'pms.common.inactive' => 'Inaktiv',
        'pms.common.inactive_suffix' => '(inaktiv)',
        'pms.common.all' => 'Alle',
        'pms.common.edit' => 'Bearbeiten',
        'pms.common.deactivate' => 'Deaktivieren',
        'pms.common.activate' => 'Aktivieren',
        'pms.common.time' => ':time Uhr',
        'pms.locale.de' => 'Deutsch',
        'pms.locale.en' => 'English',
        'pms.meta.title' => ':page – PMS',
        'pms.meta.page.dashboard' => 'Dashboard',
        'pms.meta.page.houses' => 'Häuser',
        'pms.meta.page.house_create' => 'Haus anlegen',
        'pms.meta.page.house_edit' => 'Haus bearbeiten',
        'pms.meta.page.users' => 'Benutzer',
        'pms.meta.page.user_create' => 'Benutzer anlegen',
        'pms.meta.page.user_edit' => 'Benutzer bearbeiten',
        'pms.meta.page.profile' => 'Profil',
    ];
    $en = [
        'pms.nav.dashboard' => 'Dashboard',
        'pms.nav.group.administration' => 'Administration',
        'pms.nav.houses' => 'Houses',
        'pms.nav.users' => 'Users',
        'pms.common.back_to_list' => 'Back to list',
        'pms.common.active' => 'Active',
        'pms.common.inactive' => 'Inactive',
        'pms.common.inactive_suffix' => '(inactive)',
        'pms.common.all' => 'All',
        'pms.common.edit' => 'Edit',
        'pms.common.deactivate' => 'Deactivate',
        'pms.common.activate' => 'Activate',
        'pms.common.time' => ':time',
        'pms.locale.de' => 'Deutsch',
        'pms.locale.en' => 'English',
        'pms.meta.title' => ':page – PMS',
        'pms.meta.page.dashboard' => 'Dashboard',
        'pms.meta.page.houses' => 'Houses',
        'pms.meta.page.house_create' => 'Create house',
        'pms.meta.page.house_edit' => 'Edit house',
        'pms.meta.page.users' => 'Users',
        'pms.meta.page.user_create' => 'Create user',
        'pms.meta.page.user_edit' => 'Edit user',
        'pms.meta.page.profile' => 'Profile',
    ];

    foreach ($de as $key => $value) {
        expect(trans($key, [], 'de'))->toBe($value, "de: {$key}");
    }
    foreach ($en as $key => $value) {
        expect(trans($key, [], 'en'))->toBe($value, "en: {$key}");
    }
});

it('drops the translated role names', function () {
    expect(trans()->has('pms.roles', 'de'))->toBeFalse()
        ->and(trans()->has('pms.roles', 'en'))->toBeFalse();
});
