<?php

namespace App\Http\Middleware;

use App\Support\I18n\Languages;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            $locale = in_array($user->locale, Languages::activeCodes(), true)
                ? $user->locale
                : config('app.fallback_locale');

            app()->setLocale($locale);
            Carbon::setLocale($locale);
        }

        return $next($request);
    }
}
