<?php

// Only changed keys; Laravel merges with vendor/filament/filament (UI-SPEC S1).
return [

    'heading' => 'Sign in',

    'messages' => [
        'failed' => 'The email address or password is incorrect. Contact an administrator if needed.',
    ],

    'notifications' => [
        'throttled' => [
            'title' => 'Too many sign-in attempts.',
            'body' => 'Please try again in :seconds seconds.',
        ],
    ],

    'multi_factor' => [
        'heading' => 'Confirm sign-in',
        'subheading' => 'Enter the 6-digit code from your authenticator app.',
        'form' => [
            'actions' => [
                'authenticate' => ['label' => 'Confirm code'],
            ],
        ],
    ],

];
