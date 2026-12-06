<?php

return [
    'required' => '…',
    'max' => [
        'string' => '…',
    ],
    'min' => [
        'string' => '…',
    ],
    'email' => '…',
    'unique' => '…',
    'confirmed' => '…',
    'same' => '…',
    'date_format' => '…',
    'timezone' => '…',
    'in' => '…',
    'custom' => [
        'password' => ['min' => '…'],
        'email' => ['unique' => '…'],
        'locale' => ['in' => '…'],
        'logo_path' => ['mimes' => '…', 'max' => '…'],
        'roles' => ['min' => '…'],
        'vat_id' => ['regex' => '…'],
    ],
    'attributes' => [
        'email' => '…',
        // name, password, street, zip, city, country, tax_number, vat_id, currency,
        // timezone, check_in_time, check_out_time, logo_path, roles, houses, locale
    ],
];
```
- Alle Werte stehen im Test unten. Platzhalter `:attribute`, `:max`, `:min` unverändert übernehmen.
- Anführungszeichen exakt: Deutsch `„:attribute“` (U+201E … U+201C), Englisch `“:attribute”` (U+201C … U+201D).
- `lang/en/validation.php` enthält NUR diese Schlüssel (Laravel ergänzt fehlende englische Standardtexte selbst).

## Kontext-Dateien (mitgeben)
- `tests/Feature/I18nValidationTest.php`

## Abnahme (Pest-Test, muss grün sein)
Datei: `tests/Feature/I18nValidationTest.php` – von Claude vorab committet (rot), Gwen ändert sie nicht.
```php
<?php

function validationFlatten(array $items, string $prefix = ''): array
{
    $out = [];
    foreach ($items as $key => $value) {
        $full = $prefix === '' ? (string) $key : $prefix.'.'.$key;
        if (is_array($value)) {
            $out += validationFlatten($value, $full);
        } else {
            $out[$full] = $value;
        }
    }

    return $out;
}

it('provides the german validation messages', function () {
    $de = [
        'validation.required' => 'Bitte füllen Sie das Feld „:attribute“ aus.',
        'validation.max.string' => 'Das Feld „:attribute“ darf höchstens :max Zeichen lang sein.',
        'validation.min.string' => 'Das Feld „:attribute“ muss mindestens :min Zeichen lang sein.',
        'validation.email' => 'Bitte geben Sie eine gültige E-Mail-Adresse ein.',
        'validation.unique' => 'Der Wert für „:attribute“ ist bereits vergeben.',
        'validation.confirmed' => 'Die Passwörter stimmen nicht überein.',
        'validation.same' => 'Die Passwörter stimmen nicht überein.',
        'validation.date_format' => 'Bitte geben Sie eine Uhrzeit im Format HH:MM ein, z. B. 15:00.',
        'validation.timezone' => 'Bitte wählen Sie eine gültige Zeitzone aus.',
        'validation.in' => 'Bitte wählen Sie einen gültigen Wert für „:attribute“ aus.',
        'validation.custom.password.min' => 'Das Passwort muss mindestens 8 Zeichen lang sein.',
        'validation.custom.email.unique' => 'Diese E-Mail-Adresse ist bereits vergeben.',
        'validation.custom.locale.in' => 'Bitte wählen Sie eine gültige Sprache aus.',
        'validation.custom.logo_path.mimes' => 'Das Logo muss eine Datei vom Typ PNG, JPG oder WebP sein.',
        'validation.custom.logo_path.max' => 'Das Logo darf höchstens 2 MB groß sein.',
        'validation.custom.roles.min' => 'Bitte wählen Sie mindestens eine Rolle aus.',
        'validation.custom.vat_id.regex' => 'Bitte geben Sie eine gültige USt-IdNr. ein, z. B. DE123456789.',
        'validation.attributes.email' => 'E-Mail-Adresse',
        'validation.attributes.password' => 'Passwort',
        'validation.attributes.name' => 'Name',
        'validation.attributes.street' => 'Straße und Hausnummer',
        'validation.attributes.zip' => 'PLZ',
        'validation.attributes.city' => 'Ort',
        'validation.attributes.country' => 'Land',
        'validation.attributes.tax_number' => 'Steuernummer',
        'validation.attributes.vat_id' => 'USt-IdNr.',
        'validation.attributes.currency' => 'Währung',
        'validation.attributes.timezone' => 'Zeitzone',
        'validation.attributes.check_in_time' => 'Check-in ab',
        'validation.attributes.check_out_time' => 'Check-out bis',
        'validation.attributes.logo_path' => 'Logo',
        'validation.attributes.roles' => 'Rollen',
        'validation.attributes.houses' => 'Häuser',
        'validation.attributes.locale' => 'Sprache',
    ];

    foreach ($de as $key => $value) {
        expect(trans($key, [], 'de'))->toBe($value, "de: {$key}");
    }
});

it('provides the english validation messages', function () {
    $en = [
        'validation.required' => 'Please fill in the field “:attribute”.',
        'validation.max.string' => 'The field “:attribute” may be at most :max characters long.',
        'validation.min.string' => 'The field “:attribute” must be at least :min characters long.',
        'validation.email' => 'Please enter a valid email address.',
        'validation.unique' => 'The value for “:attribute” is already taken.',
        'validation.confirmed' => 'The passwords do not match.',
        'validation.same' => 'The passwords do not match.',
        'validation.date_format' => 'Please enter a time in the format HH:MM, e.g. 15:00.',
        'validation.timezone' => 'Please select a valid time zone.',
        'validation.in' => 'Please select a valid value for “:attribute”.',
        'validation.custom.password.min' => 'The password must be at least 8 characters long.',
        'validation.custom.email.unique' => 'This email address is already taken.',
        'validation.custom.locale.in' => 'Please select a valid language.',
        'validation.custom.logo_path.mimes' => 'The logo must be a PNG, JPG or WebP file.',
        'validation.custom.logo_path.max' => 'The logo may be at most 2 MB in size.',
        'validation.custom.roles.min' => 'Please select at least one role.',
        'validation.custom.vat_id.regex' => 'Please enter a valid VAT ID, e.g. DE123456789.',
        'validation.attributes.email' => 'Email address',
        'validation.attributes.password' => 'Password',
        'validation.attributes.name' => 'Name',
        'validation.attributes.street' => 'Street and number',
        'validation.attributes.zip' => 'Postal code',
        'validation.attributes.city' => 'City',
        'validation.attributes.country' => 'Country',
        'validation.attributes.tax_number' => 'Tax number',
        'validation.attributes.vat_id' => 'VAT ID',
        'validation.attributes.currency' => 'Currency',
        'validation.attributes.timezone' => 'Time zone',
        'validation.attributes.check_in_time' => 'Check-in from',
        'validation.attributes.check_out_time' => 'Check-out until',
        'validation.attributes.logo_path' => 'Logo',
        'validation.attributes.roles' => 'Roles',
        'validation.attributes.houses' => 'Houses',
        'validation.attributes.locale' => 'Language',
    ];

    foreach ($en as $key => $value) {
        expect(trans($key, [], 'en'))->toBe($value, "en: {$key}");
    }
});

it('has identical keys in both validation files', function () {
    $de = validationFlatten(require base_path('lang/de/validation.php'));
    $en = validationFlatten(require base_path('lang/en/validation.php'));

    expect(array_keys($de))->toEqualCanonicalizing(array_keys($en));
});

it('uses the custom password message in the validator', function () {
    app()->setLocale('de');
    $validator = validator(['password' => 'short'], ['password' => 'min:8']);

    expect($validator->errors()->first('password'))->toBe('Das Passwort muss mindestens 8 Zeichen lang sein.');
});
