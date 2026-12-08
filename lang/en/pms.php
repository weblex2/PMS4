<?php

return [
    'nav' => [
        'amenities' => 'Amenities',
        'dashboard' => 'Dashboard',
        'group' => [
            'master_data' => 'Master data',
            'administration' => 'Administration',
        ],
        'houses' => 'Houses',
        'users' => 'Users',
        'roles' => 'Roles',
        'user_rights' => 'User rights',
    ],
    'admin' => [
        'label' => 'Administrator',
    ],
    'common' => [
        'name_de' => 'Name (German)',
        'name_en' => 'Name (English)',
        'back_to_list' => 'Back to list',
        'active' => 'Active',
        'inactive' => 'Inactive',
        'inactive_suffix' => '(inactive)',
        'all' => 'All',
        'edit' => 'Edit',
        'deactivate' => 'Deactivate',
        'activate' => 'Activate',
        'yes' => 'Yes',
        'no' => 'No',
        'time' => ':time',
    ],
    'locale' => [
        'de' => 'Deutsch',
        'en' => 'English',
    ],
    'meta' => [
        'title' => ':page – PMS',
        'page' => [
            'amenities' => 'Amenities',
            'amenity_create' => 'Create amenity',
            'amenity_edit' => 'Edit amenity',
            'dashboard' => 'Dashboard',
            'houses' => 'Houses',
            'house_create' => 'Create house',
            'house_edit' => 'Edit house',
            'users' => 'Users',
            'user_create' => 'Create user',
            'user_edit' => 'Edit user',
            'profile' => 'Profile',
            'roles' => 'Roles',
            'role_create' => 'Create role',
            'role_edit' => 'Edit role',
        ],
    ],
    'profile' => [
        'heading' => 'Profile',
        'sections' => [
            'profile' => 'Profile',
            'two_factor' => 'Two-factor authentication',
        ],
        'fields' => [
            'first_name' => 'First name',
            'name' => 'Last name',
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
    'dashboard' => [
        'heading' => 'Dashboard',
        'greeting' => 'Hello, :name.',
        'current_house' => [
            'title' => 'Current house',
            'house' => 'House',
            'address' => 'Address',
            'check_in' => 'Check-in from',
            'check_out' => 'Check-out until',
        ],
        'placeholder' => 'The areas for reservations, housekeeping and billing will follow in later releases.',
        'no_rights' => [
            'heading' => 'No rights in this house',
            'body' => 'Your account has no role in this house yet. Ask an administrator or an authorised person to assign you a role.',
        ],
        'no_house' => [
            'heading' => 'No house assigned',
            'body' => 'No house has been assigned to your account yet. Ask an administrator to assign you to a house.',
            'admin_heading' => 'No house exists yet',
            'admin_body' => 'No active house has been created yet. Create the first house under Administration → Houses.',
        ],
        'unavailable' => [
            'heading' => 'House unavailable',
            'body' => 'The data of this house is currently unavailable. Choose another house or contact an administrator.',
        ],
    ],
    'switcher' => [
        'menu_heading' => 'Select house',
        'aria_label' => 'Switch house. Current house: :name',
        'none_assigned' => 'No house assigned',
        'none_exist' => 'No house available',
        'notifications' => [
            'switched' => [
                'title' => 'House switched',
                'body' => 'You are now working in :name.',
            ],
            'denied' => [
                'title' => 'No access',
                'body' => 'This house is not available for your account.',
            ],
        ],
    ],
    'errors' => [
        '409' => [
            'heading' => 'House was switched',
            'body' => 'The house was switched in another window. Nothing was saved. Open the overview again.',
            'button' => 'To the overview',
        ],
        '403' => [
            'heading' => 'No access',
            'body' => 'Your account is deactivated or you do not have permission for this page. Contact an administrator.',
            'button' => 'Sign out',
        ],
        '404' => [
            'heading' => 'Page not found',
            'body' => 'The requested page does not exist or has been moved.',
            'button' => 'Go to dashboard',
        ],
        '419' => [
            'heading' => 'Session expired',
            'body' => 'Your session has expired. Please reload the page and sign in again if necessary.',
            'button' => 'Go to sign in',
        ],
    ],
    'house' => [
        'model' => 'House',
        'plural' => 'Houses',
        'list' => [
            'heading' => 'Houses',
        ],
        'actions' => [
            'create' => 'Create house',
            'save' => 'Save house',
            'deactivate' => 'Deactivate house',
            'activate' => 'Activate house',
        ],
        'columns' => [
            'name' => 'Name',
            'city' => 'City',
            'check_in' => 'Check-in from',
            'check_out' => 'Check-out until',
            'status' => 'Status',
        ],
        'filters' => [
            'status' => 'Status',
        ],
        'empty' => [
            'heading' => 'No house created yet',
            'body' => 'Create the first house so that users can be assigned to it.',
        ],
        'empty_filtered' => [
            'heading' => 'No houses found',
            'body' => 'Adjust the search or the filter.',
        ],
        'sections' => [
            'master' => 'Master data',
            'address' => 'Address',
            'tax' => 'Tax',
            'operations' => 'Operations',
            'logo' => 'Logo',
        ],
        'fields' => [
            'name' => 'House name',
            'is_active' => 'Active',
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
        ],
        'helpers' => [
            'is_active' => 'Inactive houses do not appear in the house switcher.',
            'vat_id' => 'Example: DE123456789',
            'logo' => 'PNG, JPG or WebP, 2 MB at most.',
        ],
        'notifications' => [
            'created' => [
                'title' => 'House created',
                'body' => 'The database for “:name” has been set up.',
            ],
            'saved' => [
                'title' => 'House saved',
            ],
            'activated' => [
                'title' => 'House activated',
            ],
            'failed' => [
                'title' => 'House could not be created',
                'body' => 'The database for the house could not be set up. Please contact an administrator.',
            ],
        ],
        'modal' => [
            'deactivate' => [
                'heading' => 'Deactivate house',
                'body' => '“:name” will no longer appear in the house switcher afterwards. All data is kept.',
                'confirm' => 'Deactivate house',
                'cancel' => 'Keep house',
            ],
        ],
    ],
    'country' => [
        'DE' => 'Germany',
        'AT' => 'Austria',
        'CH' => 'Switzerland',
        'IT' => 'Italy',
        'FR' => 'France',
        'NL' => 'Netherlands',
        'ES' => 'Spain',
        'CZ' => 'Czechia',
        'PL' => 'Poland',
    ],
    'currency' => [
        'EUR' => 'Euro (EUR)',
        'CHF' => 'Swiss franc (CHF)',
    ],
    'role' => [
        'notifications' => [
            'in_use' => [
                'title' => 'Role cannot be deleted',
                'body' => 'The role “:name” is still assigned: :users. Remove the assignments first.',
                'more' => 'and :count more',
            ],
            'created' => [
                'title' => 'Role created',
            ],
            'copied' => [
                'title' => 'Role created',
                'body' => '“:name” was created as a copy of “:source”. Target roles were not copied.',
            ],
            'saved' => [
                'title' => 'Role saved',
                'body' => 'The change applies immediately to all users of this role.',
            ],
        ],
        'model' => 'Role',
        'plural' => 'Roles',
        'actions' => [
            'create' => 'Create role',
            'save' => 'Save role',
            'copy' => 'Copy',
            'delete' => 'Delete',
            'matrix' => 'Go to rights matrix',
            'matrix_back' => 'Back to roles',
        ],
        'columns' => [
            'name' => 'Name',
            'rights_count' => 'Rights',
            'assignments' => 'Assignments',
            'grants_rights' => 'May manage rights of',
            'grants_assign' => 'May assign roles to',
        ],
        'empty' => [
            'heading' => 'No role created yet',
            'body' => 'Create a role to bundle rights.',
        ],
        'sections' => [
            'name' => 'Name',
            'rights' => 'Rights',
            'delegation' => 'Delegation',
            'delegation_description' => 'These settings define whose rights and roles users with this role may manage. Only administrators change them.',
        ],
        'fields' => [
            'name' => 'Role name',
            'copy_from' => 'Copy of',
            'grants_rights' => 'May manage rights of',
            'grants_assign' => 'May assign roles to',
            'copy_name' => 'Name of the new role',
        ],
        'helpers' => [
            'name' => 'Free choice, e.g. Team lead. The name is not translated.',
            'copy_from' => 'Leave empty for an empty role. Rights are copied, target roles are not.',
            'grants_rights' => 'Users with this role can change rights of users whose roles are all selected here.',
            'grants_assign' => 'Users with this role may only add and remove the roles selected here.',
        ],
        'modal' => [
            'copy' => [
                'heading' => 'Copy role',
                'body' => 'The rights of the role “:name” are copied into a new role.',
                'confirm' => 'Create copy',
                'cancel' => 'Do not copy',
            ],
            'delete' => [
                'heading' => 'Delete role',
                'body' => 'The role “:name” and its rights will be deleted. This action cannot be undone.',
                'confirm' => 'Delete role',
                'cancel' => 'Keep role',
            ],
        ],
        'validation' => [
            'name_taken' => 'A role with this name already exists.',
        ],
    ],
    'user' => [
        'model' => 'User',
        'plural' => 'Users',
        'list' => [
            'heading' => 'Users',
        ],
        'actions' => [
            'create' => 'Create user',
            'save' => 'Save user',
            'deactivate' => 'Deactivate user',
            'activate' => 'Activate user',
        ],
        'columns' => [
            'first_name' => 'First name',
            'name' => 'Last name',
            'email' => 'Email address',
            'houses' => 'Houses',
            'houses_more' => '+:count',
            'is_admin' => 'Administrator',
            'is_admin_on' => 'Administrator',
            'is_admin_off' => 'Not an administrator',
            'two_factor' => '2FA',
            'two_factor_on' => '2FA on',
            'two_factor_off' => '2FA off',
            'status' => 'Status',
        ],
        'filters' => [
            'status' => 'Status',
            'is_admin' => 'Administrator',
        ],
        'empty' => [
            'heading' => 'No users yet',
            'body' => 'Create a user and assign a role and a house.',
        ],
        'sections' => [
            'rights' => 'Rights',
            'access' => 'Access',
            'houses' => 'Houses',
            'preferences' => 'Preferences',
        ],
        'fields' => [
            'is_admin' => 'Administrator',
            'first_name' => 'First name',
            'name' => 'Last name',
            'email' => 'Email address',
            'password' => 'Password',
            'password_confirmation' => 'Repeat password',
            'is_active' => 'Active',
            'houses' => 'Houses',
            'locale' => 'Language',
        ],
        'helpers' => [
            'is_admin' => 'Administrators have all rights in all houses. Only administrators can change this setting.',
            'roles_moved' => 'Assign roles per house under User rights.',
            'password_edit' => 'Leave empty to keep the current password.',
            'is_active' => 'Deactivated users cannot sign in.',
            'houses' => 'Non-admins only see these houses in the house switcher. Admins always see all active houses.',
            'locale' => 'Interface language for this user.',
            'self_deactivate' => 'You cannot deactivate your own account.',
            'self_is_admin' => 'You cannot change your own administrator status.',
        ],
        'notifications' => [
            'created' => [
                'title' => 'User created',
                'body_houses' => 'Assign roles per house under User rights.',
            ],
            'saved' => ['title' => 'User saved'],
            'activated' => ['title' => 'User activated'],
            'last_admin' => [
                'title' => 'Last administrator',
                'body' => 'At least one active administrator must remain.',
            ],
        ],
        'modal' => [
            'remove_house' => [
                'heading' => 'Remove assignment',
                'body' => 'Roles and exceptions of “:name” in “:house” will be deleted. The change is recorded in the audit log.',
                'confirm' => 'Remove house',
                'cancel' => 'Keep assignment',
            ],
            'deactivate' => [
                'heading' => 'Deactivate user',
                'body' => ':name will no longer be able to sign in afterwards. The user is kept and can be activated again.',
                'confirm' => 'Deactivate user',
                'cancel' => 'Keep user',
            ],
        ],
    ],
    'permission' => [
        'groups' => [
            'users' => 'Users',
            'audit' => 'Audit log',
            'masterdata' => 'Master data',
            'units' => 'Rooms',
        ],
        'users' => [
            'view' => [
                'label' => 'View users',
                'helper' => 'Sees users of own houses with roles and rights. No email addresses, no administrators.',
            ],
            'rights' => [
                'manage' => [
                    'label' => 'Manage rights',
                    'helper' => 'Allows and revokes individual rights. Only for users whose roles are all target roles.',
                ],
            ],
            'roles' => [
                'assign' => [
                    'label' => 'Assign roles',
                    'helper' => 'Adds and removes roles, only from your own target list.',
                ],
            ],
        ],
        'audit' => [
            'view' => [
                'label' => 'View audit log',
                'helper' => 'Takes effect once an audit log view exists.',
            ],
        ],
        'masterdata' => [
            'view' => [
                'label' => 'View master data',
                'helper' => 'Sees room types, rooms, articles, tax rates and other master data of the house.',
            ],
            'manage' => [
                'label' => 'Change master data',
                'helper' => 'Creates and changes master data of the house.',
            ],
        ],
        'units' => [
            'block' => [
                'label' => 'Block rooms',
                'helper' => 'Blocks rooms and beds for a period and lifts blocks.',
            ],
        ],
    ],
    'rights_matrix' => [
        'heading' => 'Rights matrix',
        'note' => 'Administrators always have all rights and therefore do not appear in the matrix. Changes apply immediately.',
        'cell_label' => '“:right” for “:role”',
        'state' => [
            'allowed' => 'allowed',
            'denied' => 'not allowed',
        ],
        'notifications' => [
            'saved' => [
                'title' => 'Matrix saved',
                'body' => '“:right” is now :state for “:role”.',
            ],
        ],
    ],
    'user_rights' => [
        'nav' => 'User rights',
        'heading' => 'User rights',
        'edit_heading' => 'Rights and roles',
        'edit_subheading' => ':name in :house',
        'actions' => [
            'save_roles' => 'Save roles',
            'save_rights' => 'Save rights',
            'open' => 'Rights and roles',
        ],
        'sections' => [
            'roles' => 'Roles in house',
            'rights' => 'Rights in house',
        ],
        'columns' => [
            'choice' => 'Choice',
            'result' => 'Result',
            'origin' => 'Origin',
            'name' => 'Name',
            'roles' => 'Roles in house',
            'exceptions' => 'Exceptions',
            'right' => 'Right',
        ],
        'exceptions_count' => 'Exceptions: :count',
        'none' => 'None',
        'fields' => [
            'house' => 'House',
        ],
        'helpers' => [
            'roles' => 'Multiple roles add up. Roles you may not assign are greyed out.',
            'role_locked' => 'You may not assign this role.',
            'rights' => 'As role: the right comes from the roles. Allowed and Revoked apply only to this user in this house. Revoked overrides every role.',
            'house' => 'Defaults to the current house. Other houses only if you have user rights there.',
        ],
        'empty' => [
            'heading' => 'No users visible',
            'body' => 'There are no users in this house for your account to manage.',
        ],
        'option' => [
            'role' => 'As role',
            'allow' => 'Allowed',
            'deny' => 'Revoked',
        ],
        'result' => [
            'allowed' => 'Allowed',
            'denied' => 'Not allowed',
        ],
        'origin' => [
            'admin' => 'Administrator',
            'role' => 'Role: :roles',
            'allow' => 'Exception: allowed',
            'deny' => 'Exception: revoked',
            'deny_over' => 'Exception: revoked, overrides role: :roles',
            'none' => 'No role grants this right',
        ],
        'badges' => [
            'exception' => 'Exception',
        ],
        'unsaved' => 'Unsaved changes',
        'callouts' => [
            'admin' => 'Administrators always have all rights in all houses.',
            'self' => 'You cannot change your own rights.',
            'no_roles' => 'This user has no role in this house yet. Rights can be managed once a role is assigned.',
            'not_manageable' => 'You cannot change this user\'s rights. At least one of their roles in this house is not in your target list.',
            'escalation' => 'You can grant rights that you do not have yourself.',
        ],
        'notifications' => [
            'roles_saved' => [
                'title' => 'Roles saved',
            ],
            'rights_saved' => [
                'title' => 'Rights saved',
            ],
            'saved' => [
                'body' => 'The change applies immediately, including to running sessions.',
            ],
            'denied' => [
                'title' => 'No permission',
                'body' => 'You are not allowed to make this change. Contact an administrator if needed.',
            ],
        ],
    ],
    'api_token' => [
        'heading' => 'API tokens',
        'subheading' => 'Tokens of :name',
        'fields' => ['name' => 'Name'],
        'columns' => ['name' => 'Name', 'created_at' => 'Created', 'last_used_at' => 'Last used', 'never' => 'Never'],
        'actions' => ['create' => 'Create token', 'submit' => 'Create', 'revoke' => 'Revoke'],
        'modal' => ['heading' => 'Revoke token?', 'body' => 'Applications using this token (":name") lose access immediately.', 'confirm' => 'Revoke token', 'cancel' => 'Keep token'],
        'plain' => ['heading' => 'New token', 'body' => 'Copy it now and store it safely. The token is shown only this once.'],
        'empty' => ['heading' => 'No tokens', 'body' => 'Applications use a token to access the API.'],
        'notifications' => ['revoked' => 'Token revoked'],
    ],
    'api_error' => [
        'confirm_house_removal' => 'This would delete roles or exceptions (houses: :houses). Set confirm_house_removal to true to confirm.',
        'unauthenticated' => 'A valid token is required.',
        'forbidden' => 'Not permitted.',
        'not_found' => 'Not found.',
        'method_not_allowed' => 'Method not allowed.',
        'conflict' => 'The request conflicts with the current state.',
        'validation_failed' => 'The input is invalid.',
        'rate_limited' => 'Too many requests. Please retry later.',
        'bad_request' => 'Invalid request.',
        'server_error' => 'Internal error.',
        'service_unavailable' => 'The service is currently unavailable.',
        'https_required' => 'HTTPS access only.',
        'network_forbidden' => 'Access only from the local network or Tailscale.',
        'house_required' => 'The X-House-Id header is missing.',
        'house_unavailable' => 'The data of this house is currently unavailable.',
    ],
    'amenity' => [
        'model' => 'Amenity',
        'plural' => 'Amenities',
        'columns' => ['status' => 'Status'],
        'actions' => ['create' => 'Create amenity', 'submit' => 'Create', 'save' => 'Save amenity'],
        'notifications' => ['created' => 'Amenity created', 'saved' => 'Amenity saved'],
        'empty' => ['heading' => 'No amenities yet', 'body' => 'Add features that room types can have.'],
    ],
];
