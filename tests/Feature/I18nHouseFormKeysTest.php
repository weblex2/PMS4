<?php

it('provides the house form strings in german and english', function () {
    $de = [
        'pms.house.fields.name' => 'Name des Hauses',
        'pms.house.fields.is_active' => 'Aktiv',
        'pms.house.fields.street' => 'Straße und Hausnummer',
        'pms.house.fields.zip' => 'PLZ',
        'pms.house.fields.city' => 'Ort',
        'pms.house.fields.country' => 'Land',
        'pms.house.fields.tax_number' => 'Steuernummer',
        'pms.house.fields.vat_id' => 'USt-IdNr.',
        'pms.house.fields.currency' => 'Währung',
        'pms.house.fields.timezone' => 'Zeitzone',
        'pms.house.fields.check_in_time' => 'Check-in ab',
        'pms.house.fields.check_out_time' => 'Check-out bis',
        'pms.house.fields.logo_path' => 'Logo',
        'pms.house.helpers.is_active' => 'Inaktive Häuser erscheinen nicht im Hausumschalter.',
        'pms.house.helpers.vat_id' => 'Beispiel: DE123456789',
        'pms.house.helpers.logo' => 'PNG, JPG oder WebP, höchstens 2 MB.',
        'pms.house.notifications.created.title' => 'Haus angelegt',
        'pms.house.notifications.created.body' => 'Die Datenbank für „:name“ wurde eingerichtet.',
        'pms.house.notifications.saved.title' => 'Haus gespeichert',
        'pms.house.notifications.activated.title' => 'Haus aktiviert',
        'pms.house.notifications.failed.title' => 'Haus konnte nicht angelegt werden',
        'pms.house.notifications.failed.body' => 'Die Datenbank für das Haus konnte nicht eingerichtet werden. Bitte informieren Sie einen Administrator.',
        'pms.house.modal.deactivate.heading' => 'Haus deaktivieren',
        'pms.house.modal.deactivate.body' => '„:name“ erscheint danach nicht mehr im Hausumschalter. Alle Daten bleiben erhalten.',
        'pms.house.modal.deactivate.confirm' => 'Haus deaktivieren',
        'pms.house.modal.deactivate.cancel' => 'Haus behalten',
        'pms.country.DE' => 'Deutschland',
        'pms.country.AT' => 'Österreich',
        'pms.country.CH' => 'Schweiz',
        'pms.country.IT' => 'Italien',
        'pms.country.FR' => 'Frankreich',
        'pms.country.NL' => 'Niederlande',
        'pms.country.ES' => 'Spanien',
        'pms.country.CZ' => 'Tschechien',
        'pms.country.PL' => 'Polen',
        'pms.currency.EUR' => 'Euro (EUR)',
        'pms.currency.CHF' => 'Schweizer Franken (CHF)',
    ];
    $en = [
        'pms.house.fields.name' => 'House name',
        'pms.house.fields.is_active' => 'Active',
        'pms.house.fields.street' => 'Street and number',
        'pms.house.fields.zip' => 'Postal code',
        'pms.house.fields.city' => 'City',
        'pms.house.fields.country' => 'Country',
        'pms.house.fields.tax_number' => 'Tax number',
        'pms.house.fields.vat_id' => 'VAT ID',
        'pms.house.fields.currency' => 'Currency',
        'pms.house.fields.timezone' => 'Time zone',
        'pms.house.fields.check_in_time' => 'Check-in from',
        'pms.house.fields.check_out_time' => 'Check-out until',
        'pms.house.fields.logo_path' => 'Logo',
        'pms.house.helpers.is_active' => 'Inactive houses do not appear in the house switcher.',
        'pms.house.helpers.vat_id' => 'Example: DE123456789',
        'pms.house.helpers.logo' => 'PNG, JPG or WebP, 2 MB at most.',
        'pms.house.notifications.created.title' => 'House created',
        'pms.house.notifications.created.body' => 'The database for “:name” has been set up.',
        'pms.house.notifications.saved.title' => 'House saved',
        'pms.house.notifications.activated.title' => 'House activated',
        'pms.house.notifications.failed.title' => 'House could not be created',
        'pms.house.notifications.failed.body' => 'The database for the house could not be set up. Please contact an administrator.',
        'pms.house.modal.deactivate.heading' => 'Deactivate house',
        'pms.house.modal.deactivate.body' => '“:name” will no longer appear in the house switcher afterwards. All data is kept.',
        'pms.house.modal.deactivate.confirm' => 'Deactivate house',
        'pms.house.modal.deactivate.cancel' => 'Keep house',
        'pms.country.DE' => 'Germany',
        'pms.country.AT' => 'Austria',
        'pms.country.CH' => 'Switzerland',
        'pms.country.IT' => 'Italy',
        'pms.country.FR' => 'France',
        'pms.country.NL' => 'Netherlands',
        'pms.country.ES' => 'Spain',
        'pms.country.CZ' => 'Czechia',
        'pms.country.PL' => 'Poland',
        'pms.currency.EUR' => 'Euro (EUR)',
        'pms.currency.CHF' => 'Swiss franc (CHF)',
    ];

    foreach ($de as $key => $value) {
        expect(trans($key, [], 'de'))->toBe($value, "de: {$key}");
    }
    foreach ($en as $key => $value) {
        expect(trans($key, [], 'en'))->toBe($value, "en: {$key}");
    }
});

it('keeps part A of the house group', function () {
    expect(trans('pms.house.actions.create', [], 'de'))->toBe('Haus anlegen')
        ->and(trans('pms.house.sections.operations', [], 'en'))->toBe('Operations');
});
