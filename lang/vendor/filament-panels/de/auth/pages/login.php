<?php

// Nur geänderte Schlüssel; Laravel mergt mit vendor/filament/filament (UI-SPEC S1).
return [

    'heading' => 'Anmelden',

    'messages' => [
        'failed' => 'E-Mail-Adresse oder Passwort ist falsch. Wenden Sie sich bei Bedarf an einen Administrator.',
    ],

    'notifications' => [
        'throttled' => [
            'title' => 'Zu viele Anmeldeversuche.',
            'body' => 'Bitte versuchen Sie es in :seconds Sekunden erneut.',
        ],
    ],

    'multi_factor' => [
        'heading' => 'Anmeldung bestätigen',
        'subheading' => 'Geben Sie den 6-stelligen Code aus Ihrer Authenticator-App ein.',
        'form' => [
            'actions' => [
                'authenticate' => ['label' => 'Code bestätigen'],
            ],
        ],
    ],

];
