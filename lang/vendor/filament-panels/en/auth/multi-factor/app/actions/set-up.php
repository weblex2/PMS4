<?php

// Nur geänderte Schlüssel; Laravel mergt mit vendor/filament/filament (UI-SPEC S2/S8, gekoppelt an pms.profile.two_factor.* per MfaTranslationsTest).
return [

    'label' => 'Set up 2FA',

    'modal' => [

        'heading' => 'Set up authenticator app',

        'content' => [
            'qr_code' => ['instruction' => 'Scan the QR code with your authenticator app and enter the code it shows.'],
            'recovery_codes' => ['instruction' => 'Keep these codes safe. Each code can be used once if you lose access to your app.'],
        ],

        'form' => [
            'code' => ['label' => 'Confirmation code'],
        ],

        'actions' => [
            'submit' => ['label' => 'Confirm code'],
        ],

    ],

    'notifications' => [
        'enabled' => ['title' => 'Two-factor authentication turned on'],
    ],

];
