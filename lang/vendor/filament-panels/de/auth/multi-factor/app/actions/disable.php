<?php

// Nur geänderte Schlüssel; Laravel mergt mit vendor/filament/filament (UI-SPEC S2/S8, gekoppelt an pms.profile.two_factor.* per MfaTranslationsTest).
return [

    'label' => '2FA ausschalten',

    'modal' => [

        'heading' => 'Zwei-Faktor-Authentifizierung ausschalten',

        'description' => 'Ihr Konto ist danach nur noch durch das Passwort geschützt.',

        'actions' => [
            'submit' => ['label' => '2FA ausschalten'],
        ],

    ],

];
