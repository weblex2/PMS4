<?php

it('provides the dashboard and switcher strings in german and english', function () {
    $de = [
        'pms.dashboard.heading' => 'Dashboard',
        'pms.dashboard.greeting' => 'Hallo, :name.',
        'pms.dashboard.current_house.title' => 'Aktuelles Haus',
        'pms.dashboard.current_house.house' => 'Haus',
        'pms.dashboard.current_house.address' => 'Adresse',
        'pms.dashboard.current_house.check_in' => 'Check-in ab',
        'pms.dashboard.current_house.check_out' => 'Check-out bis',
        'pms.dashboard.placeholder' => 'Die Bereiche für Reservierungen, Housekeeping und Abrechnung folgen in den nächsten Ausbaustufen.',
        'pms.dashboard.no_house.heading' => 'Kein Haus zugeordnet',
        'pms.dashboard.no_house.body' => 'Ihrem Konto ist noch kein Haus zugeordnet. Bitten Sie einen Administrator, Sie einem Haus zuzuweisen.',
        'pms.dashboard.no_house.admin_heading' => 'Noch kein Haus vorhanden',
        'pms.dashboard.no_house.admin_body' => 'Es ist noch kein aktives Haus angelegt. Legen Sie unter Verwaltung → Häuser das erste Haus an.',
        'pms.dashboard.unavailable.heading' => 'Haus nicht verfügbar',
        'pms.dashboard.unavailable.body' => 'Die Daten dieses Hauses sind gerade nicht erreichbar. Wählen Sie ein anderes Haus oder informieren Sie einen Administrator.',
        'pms.switcher.menu_heading' => 'Haus wählen',
        'pms.switcher.aria_label' => 'Haus wechseln. Aktuelles Haus: :name',
        'pms.switcher.none_assigned' => 'Kein Haus zugeordnet',
        'pms.switcher.none_exist' => 'Kein Haus vorhanden',
        'pms.switcher.notifications.switched.title' => 'Haus gewechselt',
        'pms.switcher.notifications.switched.body' => 'Sie arbeiten jetzt in :name.',
        'pms.switcher.notifications.denied.title' => 'Kein Zugriff',
        'pms.switcher.notifications.denied.body' => 'Dieses Haus ist für Ihr Konto nicht verfügbar.',
    ];
    $en = [
        'pms.dashboard.heading' => 'Dashboard',
        'pms.dashboard.greeting' => 'Hello, :name.',
        'pms.dashboard.current_house.title' => 'Current house',
        'pms.dashboard.current_house.house' => 'House',
        'pms.dashboard.current_house.address' => 'Address',
        'pms.dashboard.current_house.check_in' => 'Check-in from',
        'pms.dashboard.current_house.check_out' => 'Check-out until',
        'pms.dashboard.placeholder' => 'The areas for reservations, housekeeping and billing will follow in later releases.',
        'pms.dashboard.no_house.heading' => 'No house assigned',
        'pms.dashboard.no_house.body' => 'No house has been assigned to your account yet. Ask an administrator to assign you to a house.',
        'pms.dashboard.no_house.admin_heading' => 'No house exists yet',
        'pms.dashboard.no_house.admin_body' => 'No active house has been created yet. Create the first house under Administration → Houses.',
        'pms.dashboard.unavailable.heading' => 'House unavailable',
        'pms.dashboard.unavailable.body' => 'The data of this house is currently unavailable. Choose another house or contact an administrator.',
        'pms.switcher.menu_heading' => 'Select house',
        'pms.switcher.aria_label' => 'Switch house. Current house: :name',
        'pms.switcher.none_assigned' => 'No house assigned',
        'pms.switcher.none_exist' => 'No house available',
        'pms.switcher.notifications.switched.title' => 'House switched',
        'pms.switcher.notifications.switched.body' => 'You are now working in :name.',
        'pms.switcher.notifications.denied.title' => 'No access',
        'pms.switcher.notifications.denied.body' => 'This house is not available for your account.',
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
        ->and(trans('pms.profile.actions.save', [], 'en'))->toBe('Save profile');
});
