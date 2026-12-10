<?php

// Rechtekatalog: Bereich => Schlüssel. Benutzer-, Häuser- und Vorlagenverwaltung bleibt Admin-only.
return [
    'users' => [
        'users.view',
        'users.rights.manage',
        'users.roles.assign',
    ],
    'audit' => [
        'audit.view',
    ],
    'masterdata' => [
        'masterdata.view',
        'masterdata.manage',
    ],
    'units' => [
        'units.block',
    ],
    'translations' => [
        'translations.manage',
    ],
];
