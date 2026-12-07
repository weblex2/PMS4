<?php

return [
    'required' => 'Please fill in the field “:attribute”.',
    'max' => [
        'string' => 'The field “:attribute” may be at most :max characters long.',
    ],
    'min' => [
        'string' => 'The field “:attribute” must be at least :min characters long.',
    ],
    'email' => 'Please enter a valid email address.',
    'unique' => 'The value for “:attribute” is already taken.',
    'confirmed' => 'The passwords do not match.',
    'same' => 'The passwords do not match.',
    'date_format' => 'Please enter a time in the format HH:MM, e.g. 15:00.',
    'timezone' => 'Please select a valid time zone.',
    'in' => 'Please select a valid value for “:attribute”.',
    'exists' => 'Please select a valid value for “:attribute”.',
    'custom' => [
        'role' => [
            'name' => [
                'unique' => 'A role with this name already exists.',
                'max' => 'The role name may be at most 50 characters long.',
            ],
        ],
        'password' => [
            'min' => 'The password must be at least 8 characters long.',
        ],
        'email' => [
            'unique' => 'This email address is already taken.',
        ],
        'locale' => [
            'in' => 'Please select a valid language.',
        ],
        // Filament-Formulare validieren unter dem Statepfad data.*
        'data.locale' => [
            'in' => 'Please select a valid language.',
        ],
        'logo_path' => [
            'mimes' => 'The logo must be a PNG, JPG or WebP file.',
            'max' => 'The logo may be at most 2 MB in size.',
        ],
        'vat_id' => [
            'regex' => 'Please enter a valid VAT ID, e.g. DE123456789.',
        ],
    ],
    'attributes' => [
        'email' => 'Email address',
        'password' => 'Password',
        'name' => 'Name',
        'street' => 'Street and number',
        'zip' => 'Postal code',
        'city' => 'City',
        'country' => 'Country',
        'tax_number' => 'Tax number',
        'vat_id' => 'VAT ID',
        'currency' => 'Currency',
        'timezone' => 'Time zone',
        'check_in_time' => 'Check-in from',
        'check_out_time' => 'Check-out until',
        'logo_path' => 'Logo',
        'houses' => 'Houses',
        'locale' => 'Language',
        'is_admin' => 'Administrator',
        'copy_from' => 'Copy of',
        'grants_rights' => 'May manage rights of',
        'grants_assign' => 'May assign roles to',
    ],
];
