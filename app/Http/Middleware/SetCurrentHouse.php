<?php

namespace App\Http\Middleware;

use App\Actions\Houses\AccessibleHouses;
use App\Services\HouseDatabase;
use App\Support\CurrentHouse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class SetCurrentHouse
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        $access = app(AccessibleHouses::class);
        $id = session('house_id');
        $house = null;

        if (is_numeric($id) && $access->canAccess($user, (int) $id)) {
            $house = $access->forUser($user)->firstWhere('id', (int) $id);
        }

        $house ??= $access->forUser($user)->first();

        if (! $house) {
            session()->forget('house_id');
            app()->instance(CurrentHouse::class, new CurrentHouse(null));

            return $next($request);
        }

        session(['house_id' => $house->id]);

        try {
            app(HouseDatabase::class)->connect($house);
            $available = true;
        } catch (RuntimeException $e) {
            Log::warning('Haus-Datenbank nicht verfügbar', ['house_id' => $house->id, 'error' => $e->getMessage()]);
            $available = false;
        }

        app()->instance(CurrentHouse::class, new CurrentHouse($house, $available));

        return $next($request);
    }
}
