<?php

// Nur geänderte Schlüssel; Laravel mergt mit vendor/filament/filament (UI-SPEC S2/S8, gekoppelt an pms.profile.two_factor.* per MfaTranslationsTest).
return [

    'management_schema' => [
        'actions' => [
            'below_content' => 'Optional. Protects your account with an additional code from an authenticator app.',
            'messages' => [
                'enabled' => 'On',
                'disabled' => 'Off',
            ],
        ],
    ],

    'login_form' => [

        'code' => [
            'label' => 'Confirmation code',
            'validation_attribute' => 'Confirmation code',
            'actions' => [
                'use_recovery_code' => ['label' => 'Use a recovery code instead'],
            ],
            'messages' => ['invalid' => 'The code is invalid or has expired. Check the time on your device and try again.'],
        ],

        'recovery_code' => [
            'label' => 'Recovery code',
            'validation_attribute' => 'Recovery code',
        ],

    ],

];
