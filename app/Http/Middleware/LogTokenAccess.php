<?php

namespace App\Http\Middleware;

use App\Models\Audit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Jeder Zugriff mit gültigem Token steht im zentralen Audit-Log.
 * Nie Header, Argumente oder Query-Werte: bei REST Methode und Routenmuster, bei MCP
 * JSON-RPC-Methode, Toolname und Fehlerkennzeichen.
 */
class LogTokenAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($token = $request->user()?->currentAccessToken()) {
            $mcp = $request->is('mcp', 'mcp/*');

            Audit::record($mcp ? 'mcp_access' : 'api_access', $token, null, [
                ...($mcp
                    ? $this->mcpCall($request, $response)
                    : ['action' => $request->method().' '.$request->route()->uri()]),
                'status' => $response->getStatusCode(),
                'house_id' => $request->attributes->get(ResolveApiHouse::ATTRIBUTE),
            ]);
        }

        return $response;
    }

    /** @return array{action: ?string, tool: ?string, error: bool} */
    private function mcpCall(Request $request, Response $response): array
    {
        $call = json_decode($request->getContent(), true);
        $reply = json_decode((string) $response->getContent(), true);
        // Beides kommt vom Client: nur Zeichenketten, begrenzt.
        $text = fn (mixed $value) => is_string($value) ? Str::limit($value, 100, '') : null;
        $method = $text(data_get($call, 'method'));

        return [
            'action' => $method,
            'tool' => $method === 'tools/call' ? $text(data_get($call, 'params.name')) : null,
            // Tool-Fehler kommen mit HTTP 200 und isError.
            'error' => $response->getStatusCode() >= 400
                || isset($reply['error'])
                || data_get($reply, 'result.isError') === true,
        ];
    }
}
