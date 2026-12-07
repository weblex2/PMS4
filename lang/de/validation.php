<?php

return [
    'required' => 'Bitte füllen Sie das Feld „:attribute“ aus.',
    'max' => [
        'string' => 'Das Feld „:attribute“ darf höchstens :max Zeichen lang sein.',
    ],
    'min' => [
        'string' => 'Das Feld „:attribute“ muss mindestens :min Zeichen lang sein.',
    ],
    'email' => 'Bitte geben Sie eine gültige E-Mail-Adresse ein.',
    'unique' => 'Der Wert für „:attribute“ ist bereits vergeben.',
    'confirmed' => 'Die Passwörter stimmen nicht überein.',
    'same' => 'Die Passwörter stimmen nicht überein.',
    'date_format' => 'Bitte geben Sie eine Uhrzeit im Format HH:MM ein, z. B. 15:00.',
    'timezone' => 'Bitte wählen Sie eine gültige Zeitzone aus.',
    'in' => 'Bitte wählen Sie einen gültigen Wert für „:attribute“ aus.',
    'exists' => 'Bitte wählen Sie einen gültigen Wert für „:attribute“ aus.',
    'custom' => [
        'role' => [
            'name' => [
                'unique' => 'Eine Rolle mit diesem Namen gibt es bereits.',
                'max' => 'Der Name der Rolle darf höchstens 50 Zeichen lang sein.',
            ],
        ],
        'password' => [
            'min' => 'Das Passwort muss mindestens 8 Zeichen lang sein.',
        ],
        'email' => [
            'unique' => 'Diese E-Mail-Adresse ist bereits vergeben.',
        ],
        'locale' => [
            'in' => 'Bitte wählen Sie eine gültige Sprache aus.',
        ],
        // Filament-Formulare validieren unter dem Statepfad data.*
        'data.locale' => [
            'in' => 'Bitte wählen Sie eine gültige Sprache aus.',
        ],
        'logo_path' => [
            'mimes' => 'Das Logo muss eine Datei vom Typ PNG, JPG oder WebP sein.',
            'max' => 'Das Logo darf höchstens 2 MB groß sein.',
        ],
        'vat_id' => [
            'regex' => 'Bitte geben Sie eine gültige USt-IdNr. ein, z. B. DE123456789.',
        ],
    ],
    'attributes' => [
        'email' => 'E-Mail-Adresse',
        'password' => 'Passwort',
        'name' => 'Name',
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
        'houses' => 'Häuser',
        'locale' => 'Sprache',
        'is_admin' => 'Administrator',
        'copy_from' => 'Kopie von',
        'grants_rights' => 'Darf Rechte verwalten bei',
        'grants_assign' => 'Darf Rollen zuweisen an',
    ],
];
