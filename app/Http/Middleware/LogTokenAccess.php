<?php

namespace App\Http\Middleware;

use App\Models\Audit;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Jeder Zugriff mit gültigem Token steht im zentralen Audit-Log.
 * Nie Header, Body oder Query-Werte: nur Methode, Routenmuster, Status, Haus.
 */
class LogTokenAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($token = $request->user()?->currentAccessToken()) {
            Audit::record('api_access', $token, null, [
                'action' => $request->method().' '.$request->route()->uri(),
                'status' => $response->getStatusCode(),
                'house_id' => $request->attributes->get(ResolveApiHouse::ATTRIBUTE),
            ]);
        }

        return $response;
    }
}
