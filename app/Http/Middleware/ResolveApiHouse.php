<?php

namespace App\Http\Middleware;

use App\Support\Api\ApiErrors;
use App\Support\Api\EnterHouse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Hauswahl über die Kopfzeile X-House-Id, nur auf hausgebundenen Routen. */
class ResolveApiHouse
{
    public const ATTRIBUTE = 'pms.house_id';

    public function __construct(private readonly EnterHouse $enter) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->headers->has('X-House-Id')) {
            return ApiErrors::response(400, 'house_required');
        }

        $house = $this->enter->handle($request->user(), $request->header('X-House-Id'));
        $request->attributes->set(self::ATTRIBUTE, $house->id);

        return $next($request);
    }
}
