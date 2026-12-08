<?php

return [
    'nav' => [
        'amenities' => 'Ausstattung',
        'dashboard' => 'Dashboard',
        'group' => [
            'master_data' => 'Stammdaten',
            'administration' => 'Verwaltung',
        ],
        'houses' => 'Häuser',
        'users' => 'Benutzer',
        'roles' => 'Rollen',
        'user_rights' => 'Benutzerrechte',
    ],
    'admin' => [
        'label' => 'Administrator',
    ],
    'common' => [
        'name_de' => 'Name (Deutsch)',
        'name_en' => 'Name (Englisch)',
        'back_to_list' => 'Zurück zur Liste',
        'active' => 'Aktiv',
        'inactive' => 'Inaktiv',
        'inactive_suffix' => '(inaktiv)',
        'all' => 'Alle',
        'edit' => 'Bearbeiten',
        'deactivate' => 'Deaktivieren',
        'activate' => 'Aktivieren',
        'yes' => 'Ja',
        'no' => 'Nein',
        'time' => ':time Uhr',
    ],
    'locale' => [
        'de' => 'Deutsch',
        'en' => 'English',
    ],
    'meta' => [
        'title' => ':page – PMS',
        'page' => [
            'amenities' => 'Ausstattung',
            'amenity_create' => 'Ausstattung anlegen',
            'amenity_edit' => 'Ausstattung bearbeiten',
            'dashboard' => 'Dashboard',
            'houses' => 'Häuser',
            'house_create' => 'Haus anlegen',
            'house_edit' => 'Haus bearbeiten',
            'users' => 'Benutzer',
            'user_create' => 'Benutzer anlegen',
            'user_edit' => 'Benutzer bearbeiten',
            'profile' => 'Profil',
            'roles' => 'Rollen',
            'role_create' => 'Rolle anlegen',
            'role_edit' => 'Rolle bearbeiten',
        ],
    ],
    'profile' => [
        'heading' => 'Profil',
        'sections' => [
            'profile' => 'Profil',
            'two_factor' => 'Zwei-Faktor-Authentifizierung',
        ],
        'fields' => [
            'first_name' => 'Vorname',
            'name' => 'Nachname',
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
        'no_rights' => [
            'heading' => 'Keine Rechte in diesem Haus',
            'body' => 'Ihr Konto hat in diesem Haus noch keine Rolle. Bitten Sie einen Administrator oder eine berechtigte Person, Ihnen eine Rolle zuzuweisen.',
        ],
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
        '409' => [
            'heading' => 'Haus wurde gewechselt',
            'body' => 'In einem anderen Fenster wurde das Haus gewechselt. Es wurde nichts gespeichert. Öffnen Sie die Übersicht neu.',
            'button' => 'Zur Übersicht',
        ],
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
        'fields' => [
            'name' => 'Name des Hauses',
            'is_active' => 'Aktiv',
            'street' => 'Straße und Hausnummer',
            'zip' => 'PLZ',
            'city' => 'Ort',
            'country' => 'Land',
            'tax_number' => 'Steuernummer',
            'vat_id' => 'USt-IdNr.',
            'currency' => 'Währung',
            'timezone' => 'Zeitzone',
            'check_in_time' => 'Check-in ab',
            'check_out_time' => 'Check-out bis',
            'logo_path' => 'Logo',
        ],
        'helpers' => [
            'is_active' => 'Inaktive Häuser erscheinen nicht im Hausumschalter.',
            'vat_id' => 'Beispiel: DE123456789',
            'logo' => 'PNG, JPG oder WebP, höchstens 2 MB.',
        ],
        'notifications' => [
            'created' => [
                'title' => 'Haus angelegt',
                'body' => 'Die Datenbank für „:name“ wurde eingerichtet.',
            ],
            'saved' => [
                'title' => 'Haus gespeichert',
            ],
            'activated' => [
                'title' => 'Haus aktiviert',
            ],
            'failed' => [
                'title' => 'Haus konnte nicht angelegt werden',
                'body' => 'Die Datenbank für das Haus konnte nicht eingerichtet werden. Bitte informieren Sie einen Administrator.',
            ],
        ],
        'modal' => [
            'deactivate' => [
                'heading' => 'Haus deaktivieren',
                'body' => '„:name“ erscheint danach nicht mehr im Hausumschalter. Alle Daten bleiben erhalten.',
                'confirm' => 'Haus deaktivieren',
                'cancel' => 'Haus behalten',
            ],
        ],
    ],
    'country' => [
        'DE' => 'Deutschland',
        'AT' => 'Österreich',
        'CH' => 'Schweiz',
        'IT' => 'Italien',
        'FR' => 'Frankreich',
        'NL' => 'Niederlande',
        'ES' => 'Spanien',
        'CZ' => 'Tschechien',
        'PL' => 'Polen',
    ],
    'currency' => [
        'EUR' => 'Euro (EUR)',
        'CHF' => 'Schweizer Franken (CHF)',
    ],
    'role' => [
        'notifications' => [
            'in_use' => [
                'title' => 'Rolle kann nicht gelöscht werden',
                'body' => 'Die Rolle „:name“ ist noch zugewiesen: :users. Entfernen Sie die Zuweisungen zuerst.',
                'more' => 'und :count weitere',
            ],
            'created' => [
                'title' => 'Rolle angelegt',
            ],
            'copied' => [
                'title' => 'Rolle angelegt',
                'body' => '„:name“ wurde als Kopie von „:source“ angelegt. Zielrollen wurden nicht übernommen.',
            ],
            'saved' => [
                'title' => 'Rolle gespeichert',
                'body' => 'Die Änderung gilt sofort für alle Benutzer dieser Rolle.',
            ],
        ],
        'model' => 'Rolle',
        'plural' => 'Rollen',
        'actions' => [
            'create' => 'Rolle anlegen',
            'save' => 'Rolle speichern',
            'copy' => 'Kopieren',
            'delete' => 'Löschen',
            'matrix' => 'Zur Rechte-Matrix',
            'matrix_back' => 'Zurück zu den Rollen',
        ],
        'columns' => [
            'name' => 'Name',
            'rights_count' => 'Rechte',
            'assignments' => 'Zuweisungen',
            'grants_rights' => 'Darf Rechte verwalten bei',
            'grants_assign' => 'Darf Rollen zuweisen an',
        ],
        'empty' => [
            'heading' => 'Noch keine Rolle angelegt',
            'body' => 'Legen Sie eine Rolle an, um Rechte zu bündeln.',
        ],
        'sections' => [
            'name' => 'Name',
            'rights' => 'Rechte',
            'delegation' => 'Delegation',
            'delegation_description' => 'Diese Angaben bestimmen, wessen Rechte und Rollen Benutzer mit dieser Rolle verwalten dürfen. Nur Administratoren ändern sie.',
        ],
        'fields' => [
            'name' => 'Name der Rolle',
            'copy_from' => 'Kopie von',
            'grants_rights' => 'Darf Rechte verwalten bei',
            'grants_assign' => 'Darf Rollen zuweisen an',
            'copy_name' => 'Name der neuen Rolle',
        ],
        'helpers' => [
            'name' => 'Frei wählbar, z. B. Teamleitung. Der Name wird nicht übersetzt.',
            'copy_from' => 'Leer lassen für eine leere Rolle. Die Rechte werden übernommen, die Zielrollen nicht.',
            'grants_rights' => 'Benutzer mit dieser Rolle können Rechte von Benutzern ändern, deren Rollen alle hier gewählt sind.',
            'grants_assign' => 'Benutzer mit dieser Rolle dürfen nur die hier gewählten Rollen hinzufügen und entfernen.',
        ],
        'modal' => [
            'copy' => [
                'heading' => 'Rolle kopieren',
                'body' => 'Die Rechte der Rolle „:name“ werden in eine neue Rolle übernommen.',
                'confirm' => 'Kopie anlegen',
                'cancel' => 'Nicht kopieren',
            ],
            'delete' => [
                'heading' => 'Rolle löschen',
                'body' => 'Die Rolle „:name“ und ihre Rechte werden gelöscht. Diese Aktion lässt sich nicht rückgängig machen.',
                'confirm' => 'Rolle löschen',
                'cancel' => 'Rolle behalten',
            ],
        ],
        'validation' => [
            'name_taken' => 'Eine Rolle mit diesem Namen gibt es bereits.',
        ],
    ],
    'user' => [
        'model' => 'Benutzer',
        'plural' => 'Benutzer',
        'list' => [
            'heading' => 'Benutzer',
        ],
        'actions' => [
            'create' => 'Benutzer anlegen',
            'save' => 'Benutzer speichern',
            'deactivate' => 'Benutzer deaktivieren',
            'activate' => 'Benutzer aktivieren',
        ],
        'columns' => [
            'first_name' => 'Vorname',
            'name' => 'Nachname',
            'email' => 'E-Mail-Adresse',
            'houses' => 'Häuser',
            'houses_more' => '+:count',
            'is_admin' => 'Administrator',
            'is_admin_on' => 'Administrator',
            'is_admin_off' => 'Kein Administrator',
            'two_factor' => '2FA',
            'two_factor_on' => '2FA eingeschaltet',
            'two_factor_off' => '2FA aus',
            'status' => 'Status',
        ],
        'filters' => [
            'status' => 'Status',
            'is_admin' => 'Administrator',
        ],
        'empty' => [
            'heading' => 'Noch keine Benutzer',
            'body' => 'Legen Sie einen Benutzer an und weisen Sie Rolle und Haus zu.',
        ],
        'sections' => [
            'rights' => 'Rechte',
            'access' => 'Zugang',
            'houses' => 'Häuser',
            'preferences' => 'Einstellungen',
        ],
        'fields' => [
            'is_admin' => 'Administrator',
            'first_name' => 'Vorname',
            'name' => 'Nachname',
            'email' => 'E-Mail-Adresse',
            'password' => 'Passwort',
            'password_confirmation' => 'Passwort wiederholen',
            'is_active' => 'Aktiv',
            'houses' => 'Häuser',
            'locale' => 'Sprache',
        ],
        'helpers' => [
            'is_admin' => 'Administratoren haben in allen Häusern alle Rechte. Nur Administratoren können diese Einstellung ändern.',
            'roles_moved' => 'Rollen je Haus vergeben Sie unter Benutzerrechte.',
            'password_edit' => 'Leer lassen, um das Passwort nicht zu ändern.',
            'is_active' => 'Deaktivierte Benutzer können sich nicht anmelden.',
            'houses' => 'Nicht-Admins sehen nur diese Häuser im Hausumschalter. Admins sehen immer alle aktiven Häuser.',
            'locale' => 'Sprache der Oberfläche für diesen Benutzer.',
            'self_deactivate' => 'Sie können Ihr eigenes Konto nicht deaktivieren.',
            'self_is_admin' => 'Sie können Ihren eigenen Administrator-Status nicht ändern.',
        ],
        'notifications' => [
            'created' => [
                'title' => 'Benutzer angelegt',
                'body_houses' => 'Rollen je Haus vergeben Sie unter Benutzerrechte.',
            ],
            'saved' => ['title' => 'Benutzer gespeichert'],
            'activated' => ['title' => 'Benutzer aktiviert'],
            'last_admin' => [
                'title' => 'Letzter Administrator',
                'body' => 'Mindestens ein aktiver Administrator muss bleiben.',
            ],
        ],
        'modal' => [
            'remove_house' => [
                'heading' => 'Zuordnung entfernen',
                'body' => 'Rollen und Ausnahmen von „:name“ in „:house“ werden gelöscht. Die Änderung wird im Audit-Log protokolliert.',
                'confirm' => 'Haus entfernen',
                'cancel' => 'Zuordnung behalten',
            ],
            'deactivate' => [
                'heading' => 'Benutzer deaktivieren',
                'body' => ':name kann sich danach nicht mehr anmelden. Der Benutzer bleibt gespeichert und kann wieder aktiviert werden.',
                'confirm' => 'Benutzer deaktivieren',
                'cancel' => 'Benutzer behalten',
            ],
        ],
    ],
    'permission' => [
        'groups' => [
            'users' => 'Benutzer',
            'audit' => 'Protokoll',
            'masterdata' => 'Stammdaten',
            'units' => 'Zimmer',
        ],
        'users' => [
            'view' => [
                'label' => 'Benutzer ansehen',
                'helper' => 'Sieht Benutzer der eigenen Häuser mit Rollen und Rechten. Keine E-Mail-Adressen, keine Administratoren.',
            ],
            'rights' => [
                'manage' => [
                    'label' => 'Rechte verwalten',
                    'helper' => 'Erlaubt und entzieht Einzelrechte. Nur bei Benutzern, deren Rollen alle Zielrollen sind.',
                ],
            ],
            'roles' => [
                'assign' => [
                    'label' => 'Rollen zuweisen',
                    'helper' => 'Fügt Rollen hinzu und entfernt sie, nur aus der eigenen Zielliste.',
                ],
            ],
        ],
        'audit' => [
            'view' => [
                'label' => 'Audit-Log ansehen',
                'helper' => 'Wirkt, sobald eine Audit-Ansicht existiert.',
            ],
        ],
        'masterdata' => [
            'view' => [
                'label' => 'Stammdaten ansehen',
                'helper' => 'Sieht Zimmertypen, Zimmer, Artikel, Steuersätze und weitere Stammdaten des Hauses.',
            ],
            'manage' => [
                'label' => 'Stammdaten ändern',
                'helper' => 'Legt Stammdaten des Hauses an und ändert sie.',
            ],
        ],
        'units' => [
            'block' => [
                'label' => 'Zimmer sperren',
                'helper' => 'Sperrt Zimmer und Betten für einen Zeitraum und hebt Sperren auf.',
            ],
        ],
    ],
    'rights_matrix' => [
        'heading' => 'Rechte-Matrix',
        'note' => 'Administratoren haben immer alle Rechte und erscheinen deshalb nicht in der Matrix. Änderungen gelten sofort.',
        'cell_label' => '„:right“ für „:role“',
        'state' => [
            'allowed' => 'erlaubt',
            'denied' => 'nicht erlaubt',
        ],
        'notifications' => [
            'saved' => [
                'title' => 'Matrix gespeichert',
                'body' => '„:right“ ist für „:role“ jetzt :state.',
            ],
        ],
    ],
    'user_rights' => [
        'nav' => 'Benutzerrechte',
        'heading' => 'Benutzerrechte',
        'edit_heading' => 'Rechte und Rollen',
        'edit_subheading' => ':name in :house',
        'actions' => [
            'save_roles' => 'Rollen speichern',
            'save_rights' => 'Rechte speichern',
            'open' => 'Rechte und Rollen',
        ],
        'sections' => [
            'roles' => 'Rollen im Haus',
            'rights' => 'Rechte im Haus',
        ],
        'columns' => [
            'choice' => 'Auswahl',
            'result' => 'Ergebnis',
            'origin' => 'Herkunft',
            'name' => 'Name',
            'roles' => 'Rollen im Haus',
            'exceptions' => 'Ausnahmen',
            'right' => 'Recht',
        ],
        'exceptions_count' => 'Ausnahmen: :count',
        'none' => 'Keine',
        'fields' => [
            'house' => 'Haus',
        ],
        'helpers' => [
            'roles' => 'Mehrere Rollen addieren sich. Rollen, die Sie nicht zuweisen dürfen, sind ausgegraut.',
            'role_locked' => 'Diese Rolle dürfen Sie nicht zuweisen.',
            'rights' => 'Wie Rolle: das Recht ergibt sich aus den Rollen. Erlaubt und Entzogen gelten nur für diesen Benutzer in diesem Haus. Entzogen schlägt jede Rolle.',
            'house' => 'Standardmäßig das aktuelle Haus. Andere Häuser nur, wenn Sie dort Rechte für Benutzer haben.',
        ],
        'empty' => [
            'heading' => 'Keine Benutzer sichtbar',
            'body' => 'In diesem Haus gibt es für Ihr Konto keine Benutzer zu verwalten.',
        ],
        'option' => [
            'role' => 'Wie Rolle',
            'allow' => 'Erlaubt',
            'deny' => 'Entzogen',
        ],
        'result' => [
            'allowed' => 'Erlaubt',
            'denied' => 'Nicht erlaubt',
        ],
        'origin' => [
            'admin' => 'Administrator',
            'role' => 'Rolle: :roles',
            'allow' => 'Ausnahme: erlaubt',
            'deny' => 'Ausnahme: entzogen',
            'deny_over' => 'Ausnahme: entzogen, überschreibt Rolle: :roles',
            'none' => 'Keine Rolle gibt dieses Recht',
        ],
        'badges' => [
            'exception' => 'Ausnahme',
        ],
        'unsaved' => 'Ungespeicherte Änderungen',
        'callouts' => [
            'admin' => 'Administratoren haben immer alle Rechte in allen Häusern.',
            'self' => 'Ihre eigenen Rechte können Sie nicht ändern.',
            'no_roles' => 'Dieser Benutzer hat in diesem Haus noch keine Rolle. Rechte lassen sich verwalten, sobald eine Rolle zugewiesen ist.',
            'not_manageable' => 'Rechte dieses Benutzers können Sie nicht ändern. Mindestens eine seiner Rollen in diesem Haus ist nicht in Ihrer Zielliste.',
            'escalation' => 'Sie können Rechte vergeben, die Sie selbst nicht besitzen.',
        ],
        'notifications' => [
            'roles_saved' => [
                'title' => 'Rollen gespeichert',
            ],
            'rights_saved' => [
                'title' => 'Rechte gespeichert',
            ],
            'saved' => [
                'body' => 'Die Änderung gilt sofort, auch für laufende Sitzungen.',
            ],
            'denied' => [
                'title' => 'Keine Berechtigung',
                'body' => 'Sie dürfen diese Änderung nicht vornehmen. Wenden Sie sich bei Bedarf an einen Administrator.',
            ],
        ],
    ],
    'api_token' => [
        'heading' => 'API-Tokens',
        'subheading' => 'Tokens von :name',
        'fields' => ['name' => 'Name'],
        'columns' => ['name' => 'Name', 'created_at' => 'Erstellt', 'last_used_at' => 'Zuletzt benutzt', 'never' => 'Noch nie'],
        'actions' => ['create' => 'Token erstellen', 'submit' => 'Erstellen', 'revoke' => 'Widerrufen'],
        'modal' => ['heading' => 'Token widerrufen?', 'body' => 'Anwendungen mit diesem Token („:name“) verlieren sofort den Zugriff.', 'confirm' => 'Token widerrufen', 'cancel' => 'Token behalten'],
        'plain' => ['heading' => 'Neuer Token', 'body' => 'Jetzt kopieren und sicher ablegen. Der Token wird nur dieses eine Mal angezeigt.'],
        'empty' => ['heading' => 'Keine Tokens', 'body' => 'Mit einem Token greifen Anwendungen auf die API zu.'],
        'notifications' => ['revoked' => 'Token widerrufen'],
    ],
    'api_error' => [
        'confirm_house_removal' => 'Dabei gingen Rollen oder Ausnahmen verloren (Häuser: :houses). Zum Bestätigen confirm_house_removal auf true setzen.',
        'unauthenticated' => 'Anmeldung mit gültigem Token erforderlich.',
        'forbidden' => 'Keine Berechtigung.',
        'not_found' => 'Nicht gefunden.',
        'method_not_allowed' => 'Methode nicht erlaubt.',
        'conflict' => 'Die Anfrage steht im Konflikt mit dem aktuellen Stand.',
        'validation_failed' => 'Die Eingaben sind ungültig.',
        'rate_limited' => 'Zu viele Anfragen. Bitte später erneut versuchen.',
        'bad_request' => 'Ungültige Anfrage.',
        'server_error' => 'Interner Fehler.',
        'service_unavailable' => 'Der Dienst ist gerade nicht verfügbar.',
        'https_required' => 'Zugriff nur über HTTPS.',
        'network_forbidden' => 'Zugriff nur aus dem lokalen Netz oder über Tailscale.',
        'house_required' => 'Die Kopfzeile X-House-Id fehlt.',
        'house_unavailable' => 'Die Daten dieses Hauses sind gerade nicht verfügbar.',
    ],
    'amenity' => [
        'model' => 'Ausstattung',
        'plural' => 'Ausstattung',
        'columns' => ['status' => 'Status'],
        'actions' => ['create' => 'Ausstattung anlegen', 'submit' => 'Anlegen', 'save' => 'Ausstattung speichern'],
        'notifications' => ['created' => 'Ausstattung angelegt', 'saved' => 'Ausstattung gespeichert'],
        'empty' => ['heading' => 'Noch keine Ausstattung', 'body' => 'Legen Sie Merkmale an, die Zimmertypen haben können.'],
    ],
];
