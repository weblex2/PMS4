<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Doku nur für aktive Benutzer: eine bestehende Web-Sitzung überlebt das Deaktivieren. */
class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) $request->user()?->is_active, 403);

        return $next($request);
    }
}
