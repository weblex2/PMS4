<?php

use App\Http\Middleware\EnsureActiveUser;
use Dedoc\Scramble\SecurityDocumentation\MiddlewareAuthSecurityStrategy;

return [
    'api_path' => 'api/v1',

    // Ohne RestrictedDocsAccess: das ließe in `local` (auch live) jeden herein.
    'middleware' => ['web', 'auth:web,sanctum', EnsureActiveUser::class],

    'security_strategy' => MiddlewareAuthSecurityStrategy::class,
];
