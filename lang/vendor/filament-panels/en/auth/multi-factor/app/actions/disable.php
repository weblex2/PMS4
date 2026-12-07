<?php

// Nur geänderte Schlüssel; Laravel mergt mit vendor/filament/filament (UI-SPEC S2/S8, gekoppelt an pms.profile.two_factor.* per MfaTranslationsTest).
return [

    'label' => 'Turn off 2FA',

    'modal' => [

        'heading' => 'Turn off two-factor authentication',

        'description' => 'Your account will then be protected by your password only.',

        'actions' => [
            'submit' => ['label' => 'Turn off 2FA'],
        ],

    ],

];
