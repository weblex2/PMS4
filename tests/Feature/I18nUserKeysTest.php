<?php

it('provides the user list strings in german and english', function () {
    $de = [
        'pms.user.model' => 'Benutzer',
        'pms.user.plural' => 'Benutzer',
        'pms.user.list.heading' => 'Benutzer',
        'pms.user.actions.create' => 'Benutzer anlegen',
        'pms.user.actions.save' => 'Benutzer speichern',
        'pms.user.actions.deactivate' => 'Benutzer deaktivieren',
        'pms.user.actions.activate' => 'Benutzer aktivieren',
        'pms.user.columns.name' => 'Nachname',
        'pms.user.columns.email' => 'E-Mail-Adresse',
        'pms.admin.label' => 'Administrator',
        'pms.common.yes' => 'Ja',
        'pms.common.no' => 'Nein',
        'pms.user.columns.is_admin_off' => 'Kein Administrator',
        'pms.user.filters.is_admin' => 'Administrator',
        'pms.user.columns.houses' => 'Häuser',
        'pms.user.columns.houses_more' => '+:count',
        'pms.user.columns.two_factor' => '2FA',
        'pms.user.columns.two_factor_on' => '2FA eingeschaltet',
        'pms.user.columns.two_factor_off' => '2FA aus',
        'pms.user.columns.status' => 'Status',
        'pms.user.filters.status' => 'Status',
        'pms.user.empty.heading' => 'Noch keine Benutzer',
        'pms.user.empty.body' => 'Legen Sie einen Benutzer an und weisen Sie Rolle und Haus zu.',
        'pms.user.sections.access' => 'Zugang',
        'pms.user.sections.houses' => 'Häuser',
        'pms.user.sections.preferences' => 'Einstellungen',
    ];
    $en = [
        'pms.user.model' => 'User',
        'pms.user.plural' => 'Users',
        'pms.user.list.heading' => 'Users',
        'pms.user.actions.create' => 'Create user',
        'pms.user.actions.save' => 'Save user',
        'pms.user.actions.deactivate' => 'Deactivate user',
        'pms.user.actions.activate' => 'Activate user',
        'pms.user.columns.name' => 'Last name',
        'pms.user.columns.email' => 'Email address',
        'pms.admin.label' => 'Administrator',
        'pms.common.yes' => 'Yes',
        'pms.common.no' => 'No',
        'pms.user.columns.is_admin_off' => 'Not an administrator',
        'pms.user.filters.is_admin' => 'Administrator',
        'pms.user.columns.houses' => 'Houses',
        'pms.user.columns.houses_more' => '+:count',
        'pms.user.columns.two_factor' => '2FA',
        'pms.user.columns.two_factor_on' => '2FA on',
        'pms.user.columns.two_factor_off' => '2FA off',
        'pms.user.columns.status' => 'Status',
        'pms.user.filters.status' => 'Status',
        'pms.user.empty.heading' => 'No users yet',
        'pms.user.empty.body' => 'Create a user and assign a role and a house.',
        'pms.user.sections.access' => 'Access',
        'pms.user.sections.houses' => 'Houses',
        'pms.user.sections.preferences' => 'Preferences',
    ];

    foreach ($de as $key => $value) {
        expect(trans($key, [], 'de'))->toBe($value, "de: {$key}");
    }
    foreach ($en as $key => $value) {
        expect(trans($key, [], 'en'))->toBe($value, "en: {$key}");
    }
});

it('drops the global role strings of the list', function () {
    foreach (['columns.roles', 'filters.role'] as $key) {
        expect(trans()->has("pms.user.{$key}", 'de'))->toBeFalse("de: {$key}")
            ->and(trans()->has("pms.user.{$key}", 'en'))->toBeFalse("en: {$key}");
    }
});

it('keeps the earlier groups', function () {
    expect(trans('pms.house.fields.vat_id', [], 'de'))->toBe('USt-IdNr.')
        ->and(trans('pms.country.CZ', [], 'en'))->toBe('Czechia');
});
