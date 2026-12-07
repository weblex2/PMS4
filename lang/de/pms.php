<?php

return [
    'nav' => [
        'dashboard' => 'Dashboard',
        'group' => [
            'administration' => 'Verwaltung',
        ],
        'houses' => 'Häuser',
        'users' => 'Benutzer',
    ],
    'roles' => [
        'admin' => 'Admin',
        'reception' => 'Rezeption',
        'housekeeping' => 'Housekeeping',
        'accounting' => 'Buchhaltung',
    ],
    'common' => [
        'back_to_list' => 'Zurück zur Liste',
        'active' => 'Aktiv',
        'inactive' => 'Inaktiv',
        'inactive_suffix' => '(inaktiv)',
        'all' => 'Alle',
        'edit' => 'Bearbeiten',
        'deactivate' => 'Deaktivieren',
        'activate' => 'Aktivieren',
        'time' => ':time Uhr',
    ],
    'locale' => [
        'de' => 'Deutsch',
        'en' => 'English',
    ],
    'meta' => [
        'title' => ':page – PMS',
        'page' => [
            'dashboard' => 'Dashboard',
            'houses' => 'Häuser',
            'house_create' => 'Haus anlegen',
            'house_edit' => 'Haus bearbeiten',
            'users' => 'Benutzer',
            'user_create' => 'Benutzer anlegen',
            'user_edit' => 'Benutzer bearbeiten',
            'profile' => 'Profil',
        ],
    ],
    'profile' => [
        'heading' => 'Profil',
        'sections' => [
            'profile' => 'Profil',
            'two_factor' => 'Zwei-Faktor-Authentifizierung',
        ],
        'fields' => [
            'name' => 'Name',
            'email' => 'E-Mail-Adresse',
            'language' => 'Sprache',
            'password' => 'Passwort',
            'password_confirmation' => 'Passwort wiederholen',
        ],
        'helpers' => [
            'language' => 'Gilt sofort nach „Profil speichern“.',
            'password' => 'Leer lassen, um das Passwort nicht zu ändern.',
        ],
        'actions' => [
            'save' => 'Profil speichern',
        ],
        'notifications' => [
            'saved' => [
                'title' => 'Profil gespeichert',
            ],
            'two_factor_enabled' => [
                'title' => 'Zwei-Faktor-Authentifizierung eingeschaltet',
            ],
        ],
        'two_factor' => [
            'description' => 'Optional. Schützt Ihr Konto zusätzlich mit einem Code aus einer Authenticator-App.',
            'status_off' => 'Ausgeschaltet',
            'status_on' => 'Eingeschaltet',
            'setup' => [
                'action' => '2FA einrichten',
                'heading' => 'Authenticator-App einrichten',
                'steps' => 'Scannen Sie den QR-Code mit Ihrer Authenticator-App und geben Sie den angezeigten Code ein.',
                'code' => 'Bestätigungscode',
                'confirm' => 'Code bestätigen',
            ],
            'recovery' => [
                'heading' => 'Wiederherstellungscodes',
                'body' => 'Bewahren Sie diese Codes sicher auf. Jeder Code kann einmal verwendet werden, falls Sie keinen Zugriff auf Ihre App haben.',
                'copy' => 'Codes kopieren',
            ],
            'disable' => [
                'action' => '2FA ausschalten',
                'heading' => 'Zwei-Faktor-Authentifizierung ausschalten',
                'body' => 'Ihr Konto ist danach nur noch durch das Passwort geschützt.',
                'confirm' => '2FA ausschalten',
                'cancel' => '2FA eingeschaltet lassen',
            ],
        ],
    ],
    'dashboard' => [
        'heading' => 'Dashboard',
        'greeting' => 'Hallo, :name.',
        'current_house' => [
            'title' => 'Aktuelles Haus',
            'house' => 'Haus',
            'address' => 'Adresse',
            'check_in' => 'Check-in ab',
            'check_out' => 'Check-out bis',
        ],
        'placeholder' => 'Die Bereiche für Reservierungen, Housekeeping und Abrechnung folgen in den nächsten Ausbaustufen.',
        'no_house' => [
            'heading' => 'Kein Haus zugeordnet',
            'body' => 'Ihrem Konto ist noch kein Haus zugeordnet. Bitten Sie einen Administrator, Sie einem Haus zuzuweisen.',
            'admin_heading' => 'Noch kein Haus vorhanden',
            'admin_body' => 'Es ist noch kein aktives Haus angelegt. Legen Sie unter Verwaltung → Häuser das erste Haus an.',
        ],
        'unavailable' => [
            'heading' => 'Haus nicht verfügbar',
            'body' => 'Die Daten dieses Hauses sind gerade nicht erreichbar. Wählen Sie ein anderes Haus oder informieren Sie einen Administrator.',
        ],
    ],
    'switcher' => [
        'menu_heading' => 'Haus wählen',
        'aria_label' => 'Haus wechseln. Aktuelles Haus: :name',
        'none_assigned' => 'Kein Haus zugeordnet',
        'none_exist' => 'Kein Haus vorhanden',
        'notifications' => [
            'switched' => [
                'title' => 'Haus gewechselt',
                'body' => 'Sie arbeiten jetzt in :name.',
            ],
            'denied' => [
                'title' => 'Kein Zugriff',
                'body' => 'Dieses Haus ist für Ihr Konto nicht verfügbar.',
            ],
        ],
    ],
    'errors' => [
        '403' => [
            'heading' => 'Kein Zugriff',
            'body' => 'Ihr Konto ist deaktiviert oder Sie haben keine Berechtigung für diese Seite. Wenden Sie sich an einen Administrator.',
            'button' => 'Abmelden',
        ],
        '404' => [
            'heading' => 'Seite nicht gefunden',
            'body' => 'Die angeforderte Seite existiert nicht oder wurde verschoben.',
            'button' => 'Zum Dashboard',
        ],
        '419' => [
            'heading' => 'Sitzung abgelaufen',
            'body' => 'Ihre Sitzung ist abgelaufen. Bitte laden Sie die Seite neu und melden Sie sich bei Bedarf erneut an.',
            'button' => 'Zur Anmeldung',
        ],
    ],
    'house' => [
        'model' => 'Haus',
        'plural' => 'Häuser',
        'list' => [
            'heading' => 'Häuser',
        ],
        'actions' => [
            'create' => 'Haus anlegen',
            'save' => 'Haus speichern',
            'deactivate' => 'Haus deaktivieren',
            'activate' => 'Haus aktivieren',
        ],
        'columns' => [
            'name' => 'Name',
            'city' => 'Ort',
            'check_in' => 'Check-in ab',
            'check_out' => 'Check-out bis',
            'status' => 'Status',
        ],
        'filters' => [
            'status' => 'Status',
        ],
        'empty' => [
            'heading' => 'Noch kein Haus angelegt',
            'body' => 'Legen Sie das erste Haus an, damit Benutzer zugeordnet werden können.',
        ],
        'empty_filtered' => [
            'heading' => 'Keine Häuser gefunden',
            'body' => 'Passen Sie die Suche oder den Filter an.',
        ],
        'sections' => [
            'master' => 'Stammdaten',
            'address' => 'Adresse',
            'tax' => 'Steuer',
            'operations' => 'Betrieb',
            'logo' => 'Logo',
        ],
    ],
];
