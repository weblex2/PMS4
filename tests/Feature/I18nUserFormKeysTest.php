<?php

it('provides the user form strings in german and english', function () {
    $de = [
        'pms.user.fields.name' => 'Nachname',
        'pms.user.fields.email' => 'E-Mail-Adresse',
        'pms.user.fields.password' => 'Passwort',
        'pms.user.fields.password_confirmation' => 'Passwort wiederholen',
        'pms.user.fields.is_active' => 'Aktiv',
        'pms.user.fields.houses' => 'Häuser',
        'pms.user.fields.locale' => 'Sprache',
        'pms.user.helpers.password_edit' => 'Leer lassen, um das Passwort nicht zu ändern.',
        'pms.user.helpers.is_active' => 'Deaktivierte Benutzer können sich nicht anmelden.',
        'pms.user.helpers.houses' => 'Nicht-Admins sehen nur diese Häuser im Hausumschalter. Admins sehen immer alle aktiven Häuser.',
        'pms.user.helpers.locale' => 'Sprache der Oberfläche für diesen Benutzer.',
        'pms.user.helpers.self_deactivate' => 'Sie können Ihr eigenes Konto nicht deaktivieren.',
        'pms.user.sections.rights' => 'Rechte',
        'pms.user.fields.is_admin' => 'Administrator',
        'pms.user.helpers.is_admin' => 'Administratoren haben in allen Häusern alle Rechte. Nur Administratoren können diese Einstellung ändern.',
        'pms.user.helpers.self_is_admin' => 'Sie können Ihren eigenen Administrator-Status nicht ändern.',
        'pms.user.notifications.created.title' => 'Benutzer angelegt',
        'pms.user.notifications.saved.title' => 'Benutzer gespeichert',
        'pms.user.notifications.activated.title' => 'Benutzer aktiviert',
        'pms.user.modal.deactivate.heading' => 'Benutzer deaktivieren',
        'pms.user.modal.deactivate.body' => ':name kann sich danach nicht mehr anmelden. Der Benutzer bleibt gespeichert und kann wieder aktiviert werden.',
        'pms.user.modal.deactivate.confirm' => 'Benutzer deaktivieren',
        'pms.user.modal.deactivate.cancel' => 'Benutzer behalten',
    ];
    $en = [
        'pms.user.fields.name' => 'Last name',
        'pms.user.fields.email' => 'Email address',
        'pms.user.fields.password' => 'Password',
        'pms.user.fields.password_confirmation' => 'Repeat password',
        'pms.user.fields.is_active' => 'Active',
        'pms.user.fields.houses' => 'Houses',
        'pms.user.fields.locale' => 'Language',
        'pms.user.helpers.password_edit' => 'Leave empty to keep the current password.',
        'pms.user.helpers.is_active' => 'Deactivated users cannot sign in.',
        'pms.user.helpers.houses' => 'Non-admins only see these houses in the house switcher. Admins always see all active houses.',
        'pms.user.helpers.locale' => 'Interface language for this user.',
        'pms.user.helpers.self_deactivate' => 'You cannot deactivate your own account.',
        'pms.user.sections.rights' => 'Rights',
        'pms.user.fields.is_admin' => 'Administrator',
        'pms.user.helpers.is_admin' => 'Administrators have all rights in all houses. Only administrators can change this setting.',
        'pms.user.helpers.self_is_admin' => 'You cannot change your own administrator status.',
        'pms.user.notifications.created.title' => 'User created',
        'pms.user.notifications.saved.title' => 'User saved',
        'pms.user.notifications.activated.title' => 'User activated',
        'pms.user.modal.deactivate.heading' => 'Deactivate user',
        'pms.user.modal.deactivate.body' => ':name will no longer be able to sign in afterwards. The user is kept and can be activated again.',
        'pms.user.modal.deactivate.confirm' => 'Deactivate user',
        'pms.user.modal.deactivate.cancel' => 'Keep user',
    ];

    foreach ($de as $key => $value) {
        expect(trans($key, [], 'de'))->toBe($value, "de: {$key}");
    }
    foreach ($en as $key => $value) {
        expect(trans($key, [], 'en'))->toBe($value, "en: {$key}");
    }
});

it('drops the global role strings of the form', function () {
    foreach (['fields.roles', 'helpers.roles', 'sections.roles'] as $key) {
        expect(trans()->has("pms.user.{$key}", 'de'))->toBeFalse("de: {$key}")
            ->and(trans()->has("pms.user.{$key}", 'en'))->toBeFalse("en: {$key}");
    }
});

it('keeps part A of the user group', function () {
    expect(trans('pms.user.actions.create', [], 'de'))->toBe('Benutzer anlegen')
        ->and(trans('pms.user.sections.preferences', [], 'en'))->toBe('Preferences');
});
