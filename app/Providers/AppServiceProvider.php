<?php

namespace App\Providers;

use App\Models\House;
use App\Observers\HouseObserver;
use App\Support\CurrentHouse;
use Illuminate\Cache\RateLimiting\Limit;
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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        House::observe(HouseObserver::class);

        RateLimiter::for('pms-token', fn (Request $request) => Limit::perMinute((int) config('pms.api_rate_limit'))
            ->by($request->user()?->currentAccessToken()?->getKey() ?? $request->ip()));

        // Tokens inaktiver Benutzer gelten nicht.
        Sanctum::authenticateAccessTokensUsing(
            fn ($token, bool $isValid) => $isValid && (bool) $token->tokenable?->is_active,
        );
    }
}
