<?php

// Nur geänderte Schlüssel; Laravel mergt mit vendor/filament/filament (UI-SPEC S2/S8, gekoppelt an pms.profile.two_factor.* per MfaTranslationsTest).
return [

    'label' => '2FA einrichten',

    'modal' => [

        'heading' => 'Authenticator-App einrichten',

        'content' => [
            'qr_code' => ['instruction' => 'Scannen Sie den QR-Code mit Ihrer Authenticator-App und geben Sie den angezeigten Code ein.'],
            'recovery_codes' => ['instruction' => 'Bewahren Sie diese Codes sicher auf. Jeder Code kann einmal verwendet werden, falls Sie keinen Zugriff auf Ihre App haben.'],
        ],

        'form' => [
            'code' => ['label' => 'Bestätigungscode'],
        ],

        'actions' => [
            'submit' => ['label' => 'Code bestätigen'],
        ],

    ],

    'notifications' => [
        'enabled' => ['title' => 'Zwei-Faktor-Authentifizierung eingeschaltet'],
    ],

];
