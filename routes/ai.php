<?php

use App\Http\Middleware\LogTokenAccess;
use App\Http\Middleware\SetLocale;
use App\Mcp\Servers\PmsServer;
use Laravel\Mcp\Facades\Mcp;

// Transport-Schranke global, Reihenfolge Log vor Limit über die Prioritätsliste (bootstrap/app.php).
Mcp::web('/mcp', PmsServer::class)
    ->middleware(['auth:sanctum', SetLocale::class, LogTokenAccess::class, 'throttle:pms-token']);
