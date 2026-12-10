<?php

namespace App\Providers;

use App\Http\Middleware\ResolveApiHouse;
use App\Models\House;
use App\Observers\HouseObserver;
use App\Support\CurrentHouse;
use App\Support\I18n\DatabaseOverlayLoader;
use App\Support\I18n\TranslationOverrides;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(CurrentHouse::class, fn () => new CurrentHouse());

        // DB-Overrides über den Sprachdateien (I18N-03), Dateien bleiben Fallback.
        $this->app->singleton(TranslationOverrides::class);
        $this->app->extend('translation.loader', fn (Loader $inner, $app) => new DatabaseOverlayLoader($inner, $app->make(TranslationOverrides::class)));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        House::observe(HouseObserver::class);

        // Doku: hausgebundene Operationen verlangen die Kopfzeile X-House-Id.
        Scramble::configure()->withOperationTransformers(function (Operation $operation, RouteInfo $routeInfo): void {
            if (in_array(ResolveApiHouse::class, $routeInfo->route->gatherMiddleware(), true)) {
                $operation->addParameters([
                    Parameter::make('X-House-Id', 'header')
                        ->setSchema(Schema::fromType(new IntegerType))
                        ->required(true),
                ]);
            }
        });

        RateLimiter::for('pms-token', fn (Request $request) => Limit::perMinute((int) config('pms.api_rate_limit'))
            ->by($request->user()?->currentAccessToken()?->getKey() ?? $request->ip()));

        // Tokens inaktiver Benutzer gelten nicht.
        Sanctum::authenticateAccessTokensUsing(
            fn ($token, bool $isValid) => $isValid && (bool) $token->tokenable?->is_active,
        );
    }
}
