<?php

return [
    'api_path' => 'api/v1',

    // Ohne RestrictedDocsAccess: das ließe in `local` (auch live) jeden herein.
    'middleware' => ['web', 'auth:web'],
];
