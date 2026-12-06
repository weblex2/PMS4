<?php

return [
    'nav' => [
        'dashboard' => 'Dashboard',
        'group' => [
            'administration' => 'Administration',
        ],
        'houses' => 'Houses',
        'users' => 'Users',
    ],
    'roles' => [
        'admin' => 'Admin',
        'reception' => 'Reception',
        'housekeeping' => 'Housekeeping',
        'accounting' => 'Accounting',
    ],
    'common' => [
        'back_to_list' => 'Back to list',
        'active' => 'Active',
        'inactive' => 'Inactive',
        'inactive_suffix' => '(inactive)',
        'all' => 'All',
        'edit' => 'Edit',
        'deactivate' => 'Deactivate',
        'activate' => 'Activate',
        'time' => ':time',
    ],
    'locale' => [
        'de' => 'Deutsch',
        'en' => 'English',
    ],
    'meta' => [
        'title' => ':page – PMS',
        'page' => [
            'dashboard' => 'Dashboard',
            'houses' => 'Houses',
            'house_create' => 'Create house',
            'house_edit' => 'Edit house',
            'users' => 'Users',
            'user_create' => 'Create user',
            'user_edit' => 'Edit user',
            'profile' => 'Profile',
        ],
    ],
    'profile' => [
        'heading' => 'Profile',
        'sections' => [
            'profile' => 'Profile',
            'two_factor' => 'Two-factor authentication',
        ],
        'fields' => [
            'name' => 'Name',
            'email' => 'Email address',
            'language' => 'Language',
            'password' => 'Password',
            'password_confirmation' => 'Repeat password',
        ],
        'helpers' => [
            'language' => 'Applies immediately after “Save profile”.',
            'password' => 'Leave empty to keep the current password.',
        ],
        'actions' => [
            'save' => 'Save profile',
        ],
        'notifications' => [
            'saved' => [
                'title' => 'Profile saved',
            ],
            'two_factor_enabled' => [
                'title' => 'Two-factor authentication turned on',
            ],
        ],
        'two_factor' => [
            'description' => 'Optional. Protects your account with an additional code from an authenticator app.',
            'status_off' => 'Off',
            'status_on' => 'On',
            'setup' => [
                'action' => 'Set up 2FA',
                'heading' => 'Set up authenticator app',
                'steps' => 'Scan the QR code with your authenticator app and enter the code it shows.',
                'code' => 'Confirmation code',
                'confirm' => 'Confirm code',
            ],
            'recovery' => [
                'heading' => 'Recovery codes',
                'body' => 'Keep these codes safe. Each code can be used once if you lose access to your app.',
                'copy' => 'Copy codes',
            ],
            'disable' => [
                'action' => 'Turn off 2FA',
                'heading' => 'Turn off two-factor authentication',
                'body' => 'Your account will then be protected by your password only.',
                'confirm' => 'Turn off 2FA',
                'cancel' => 'Keep 2FA on',
            ],
        ],
    ],
];
