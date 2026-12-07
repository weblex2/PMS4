<?php

it('provides the house list strings in german and english', function () {
    $de = [
        'pms.house.model' => 'Haus',
        'pms.house.plural' => 'Häuser',
        'pms.house.list.heading' => 'Häuser',
        'pms.house.actions.create' => 'Haus anlegen',
        'pms.house.actions.save' => 'Haus speichern',
        'pms.house.actions.deactivate' => 'Haus deaktivieren',
        'pms.house.actions.activate' => 'Haus aktivieren',
        'pms.house.columns.name' => 'Name',
        'pms.house.columns.city' => 'Ort',
        'pms.house.columns.check_in' => 'Check-in ab',
        'pms.house.columns.check_out' => 'Check-out bis',
        'pms.house.columns.status' => 'Status',
        'pms.house.filters.status' => 'Status',
        'pms.house.empty.heading' => 'Noch kein Haus angelegt',
        'pms.house.empty.body' => 'Legen Sie das erste Haus an, damit Benutzer zugeordnet werden können.',
        'pms.house.empty_filtered.heading' => 'Keine Häuser gefunden',
        'pms.house.empty_filtered.body' => 'Passen Sie die Suche oder den Filter an.',
        'pms.house.sections.master' => 'Stammdaten',
        'pms.house.sections.address' => 'Adresse',
        'pms.house.sections.tax' => 'Steuer',
        'pms.house.sections.operations' => 'Betrieb',
        'pms.house.sections.logo' => 'Logo',
    ];
    $en = [
        'pms.house.model' => 'House',
        'pms.house.plural' => 'Houses',
        'pms.house.list.heading' => 'Houses',
        'pms.house.actions.create' => 'Create house',
        'pms.house.actions.save' => 'Save house',
        'pms.house.actions.deactivate' => 'Deactivate house',
        'pms.house.actions.activate' => 'Activate house',
        'pms.house.columns.name' => 'Name',
        'pms.house.columns.city' => 'City',
        'pms.house.columns.check_in' => 'Check-in from',
        'pms.house.columns.check_out' => 'Check-out until',
        'pms.house.columns.status' => 'Status',
        'pms.house.filters.status' => 'Status',
        'pms.house.empty.heading' => 'No house created yet',
        'pms.house.empty.body' => 'Create the first house so that users can be assigned to it.',
        'pms.house.empty_filtered.heading' => 'No houses found',
        'pms.house.empty_filtered.body' => 'Adjust the search or the filter.',
        'pms.house.sections.master' => 'Master data',
        'pms.house.sections.address' => 'Address',
        'pms.house.sections.tax' => 'Tax',
        'pms.house.sections.operations' => 'Operations',
        'pms.house.sections.logo' => 'Logo',
    ];

    foreach ($de as $key => $value) {
        expect(trans($key, [], 'de'))->toBe($value, "de: {$key}");
    }
    foreach ($en as $key => $value) {
        expect(trans($key, [], 'en'))->toBe($value, "en: {$key}");
    }
});

it('keeps the earlier groups', function () {
    expect(trans('pms.errors.404.heading', [], 'de'))->toBe('Seite nicht gefunden')
        ->and(trans('pms.switcher.menu_heading', [], 'en'))->toBe('Select house');
});
