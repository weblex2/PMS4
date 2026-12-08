<?php

namespace App\Providers;

use App\Models\House;
use App\Observers\HouseObserver;
use App\Support\CurrentHouse;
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

        // Tokens inaktiver Benutzer gelten nicht.
        Sanctum::authenticateAccessTokensUsing(
            fn ($token, bool $isValid) => $isValid && (bool) $token->tokenable?->is_active,
        );
    }
}
