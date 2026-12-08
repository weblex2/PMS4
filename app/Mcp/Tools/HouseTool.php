<?php

namespace App\Mcp\Tools;

use App\Http\Middleware\ResolveApiHouse;
use App\Support\Api\EnterHouse;
use Laravel\Mcp\Request;

/** Basis hausgebundener Tools: `execute` ruft als Erstes `enterHouse`. */
abstract class HouseTool extends PmsTool
{
    /** Zustandslos je Aufruf: derselbe Hauszugang wie REST, Haus aus dem Argument `house_id`. */
    protected function enterHouse(Request $request): int
    {
        $house = app(EnterHouse::class)->handle($request->user(), $request->get('house_id'));
        // Für den Zugriffslog (LogTokenAccess).
        request()->attributes->set(ResolveApiHouse::ATTRIBUTE, $house->id);

        return $house->id;
    }
}
