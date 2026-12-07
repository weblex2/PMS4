<?php

// Nur geänderte Schlüssel; Laravel mergt mit vendor/filament/filament (UI-SPEC S2/S8, gekoppelt an pms.profile.two_factor.* per MfaTranslationsTest).
return [

    'management_schema' => [
        'actions' => [
            'below_content' => 'Optional. Schützt Ihr Konto zusätzlich mit einem Code aus einer Authenticator-App.',
            'messages' => [
                'enabled' => 'Eingeschaltet',
                'disabled' => 'Ausgeschaltet',
            ],
        ],
    ],

    'login_form' => [

        'code' => [
            'label' => 'Bestätigungscode',
            'validation_attribute' => 'Bestätigungscode',
            'actions' => [
                'use_recovery_code' => ['label' => 'Stattdessen Wiederherstellungscode verwenden'],
            ],
            'messages' => ['invalid' => 'Der Code ist ungültig oder abgelaufen. Prüfen Sie die Uhrzeit Ihres Geräts und versuchen Sie es erneut.'],
        ],

        'recovery_code' => [
            'label' => 'Wiederherstellungscode',
            'validation_attribute' => 'Wiederherstellungscode',
        ],

    ],

];
