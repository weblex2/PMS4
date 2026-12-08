<?php

namespace App\Http\Middleware;

use App\Support\Api\ApiErrors;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * API, MCP und Doku nur per HTTPS aus LAN oder Tailscale (D-05).
 *
 * Global registriert: als Route-Middleware könnte die Prioritätssortierung sie hinter auth schieben.
 */
class RestrictApiTransport
{
    private const PATHS = ['api/*', 'mcp', 'mcp/*', 'docs/api*'];

    private const NETWORKS = [
        '127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10',
        '::1', 'fc00::/7', 'fe80::/10',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is(...self::PATHS)) {
            return $next($request);
        }

        if (! $request->secure()) {
            return ApiErrors::response(403, 'https_required');
        }

        if (! IpUtils::checkIp((string) $request->ip(), self::NETWORKS)) {
            return ApiErrors::response(403, 'network_forbidden');
        }

        return $next($request);
    }
}
