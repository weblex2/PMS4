<?php

use App\Http\Controllers\Api\V1\AmenityController;
use App\Http\Controllers\Api\V1\ArticleController;
use App\Http\Controllers\Api\V1\ArticleGroupController;
use App\Http\Controllers\Api\V1\GuestCategoryController;
use App\Http\Controllers\Api\V1\HouseController;
use App\Http\Controllers\Api\V1\HouseUserController;
use App\Http\Controllers\Api\V1\LanguageController;
use App\Http\Controllers\Api\V1\MealTypeController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NumberSequenceController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\RoomController;
use App\Http\Controllers\Api\V1\RoomTypeController;
use App\Http\Controllers\Api\V1\TaxRateController;
use App\Http\Controllers\Api\V1\TranslationController;
use App\Http\Controllers\Api\V1\UnitBlockController;
use App\Http\Controllers\Api\V1\UnitController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Middleware\LogTokenAccess;
use App\Http\Middleware\ResolveApiHouse;
use App\Http\Middleware\SetLocale;
use App\Http\Resources\V1\HouseResource;
use App\Support\CurrentHouse;
use Illuminate\Support\Facades\Route;

// Transport-Schranke (HTTPS, LAN/Tailscale) ist global registriert, siehe bootstrap/app.php.
// Die Reihenfolge Log vor Limit erzwingt zusätzlich die Prioritätsliste dort.
Route::prefix('v1')
    ->middleware(['auth:sanctum', SetLocale::class, LogTokenAccess::class, 'throttle:pms-token'])
    ->group(function () {
        Route::get('me', MeController::class);

        // IDs sind reine Zahlen ohne Modellbindung: die Actions prüfen das Recht vor der Auflösung.
        $number = '[0-9]{1,18}';

        // Hausgebundene Routen.
        Route::middleware(ResolveApiHouse::class)->group(function () use ($number) {
            Route::get('houses/current', fn () => new HouseResource(app(CurrentHouse::class)->house));

            Route::get('house-users', [HouseUserController::class, 'index']);
            Route::get('house-users/{id}/rights', [HouseUserController::class, 'rights'])->where('id', $number);
            Route::put('house-users/{id}/roles', [HouseUserController::class, 'setRoles'])->where('id', $number);
            Route::put('house-users/{id}/rights/{permission}', [HouseUserController::class, 'setRight'])->where('id', $number);
            // Rollenvorlagen sind nur lesbar.
            Route::get('roles', [RoleController::class, 'index']);

            // Stammdaten.
            Route::get('tax-rates', [TaxRateController::class, 'index']);
            Route::post('tax-rates', [TaxRateController::class, 'store']);
            Route::patch('tax-rates/{id}', [TaxRateController::class, 'update'])->where('id', $number);
            Route::put('tax-rates/{id}/values', [TaxRateController::class, 'setValue'])->where('id', $number);
            Route::delete('tax-rates/{id}/values/{valueId}', [TaxRateController::class, 'destroyValue'])->where(['id' => $number, 'valueId' => $number]);
            Route::get('guest-categories', [GuestCategoryController::class, 'index']);
            Route::post('guest-categories', [GuestCategoryController::class, 'store']);
            Route::patch('guest-categories/{id}', [GuestCategoryController::class, 'update'])->where('id', $number);
            Route::get('meal-types', [MealTypeController::class, 'index']);
            Route::post('meal-types', [MealTypeController::class, 'store']);
            Route::patch('meal-types/{id}', [MealTypeController::class, 'update'])->where('id', $number);
            Route::get('article-groups', [ArticleGroupController::class, 'index']);
            Route::post('article-groups', [ArticleGroupController::class, 'store']);
            Route::patch('article-groups/{id}', [ArticleGroupController::class, 'update'])->where('id', $number);
            Route::get('articles', [ArticleController::class, 'index']);
            Route::post('articles', [ArticleController::class, 'store']);
            Route::patch('articles/{id}', [ArticleController::class, 'update'])->where('id', $number);
            Route::get('amenities', [AmenityController::class, 'index']);
            Route::post('amenities', [AmenityController::class, 'store']);
            Route::patch('amenities/{id}', [AmenityController::class, 'update'])->where('id', $number);

            // Inventar.
            Route::get('room-types', [RoomTypeController::class, 'index']);
            Route::post('room-types', [RoomTypeController::class, 'store']);
            Route::patch('room-types/{id}', [RoomTypeController::class, 'update'])->where('id', $number);
            Route::get('rooms', [RoomController::class, 'index']);
            Route::post('rooms', [RoomController::class, 'store']);
            Route::patch('rooms/{id}', [RoomController::class, 'update'])->where('id', $number);
            Route::post('rooms/{id}/beds', [RoomController::class, 'addBed'])->where('id', $number);
            Route::get('units', [UnitController::class, 'index']);
            Route::patch('units/{id}', [UnitController::class, 'update'])->where('id', $number);
            Route::get('unit-blocks', [UnitBlockController::class, 'index']);
            Route::post('unit-blocks', [UnitBlockController::class, 'store']);
            Route::patch('unit-blocks/{id}', [UnitBlockController::class, 'update'])->where('id', $number);
            Route::delete('unit-blocks/{id}', [UnitBlockController::class, 'destroy'])->where('id', $number);
        });

        Route::get('houses', [HouseController::class, 'index']);
        Route::post('houses', [HouseController::class, 'store']);
        Route::get('houses/{id}', [HouseController::class, 'show'])->where('id', $number);
        Route::patch('houses/{id}', [HouseController::class, 'update'])->where('id', $number);
        Route::put('houses/{id}/active', [HouseController::class, 'setActive'])->where('id', $number);

        // Zentrale Nummernkreise (nur Admin).
        Route::get('number-sequences', [NumberSequenceController::class, 'index']);
        Route::post('number-sequences', [NumberSequenceController::class, 'store']);
        Route::patch('number-sequences/{id}', [NumberSequenceController::class, 'update'])->where('id', $number);
        Route::delete('number-sequences/{id}', [NumberSequenceController::class, 'destroy'])->where('id', $number);

        // Oberflächentexte und Sprachen (global, Recht translations.manage); Schlüssel stehen im Body.
        Route::get('translations', [TranslationController::class, 'index']);
        Route::put('translations', [TranslationController::class, 'update']);
        Route::post('translations/reset', [TranslationController::class, 'reset']);
        Route::get('languages', [LanguageController::class, 'index']);
        Route::post('languages', [LanguageController::class, 'store']);
        Route::patch('languages/{id}', [LanguageController::class, 'update'])->where('id', $number);

        Route::get('users', [UserController::class, 'index']);
        Route::post('users', [UserController::class, 'store']);
        Route::get('users/{id}', [UserController::class, 'show'])->where('id', $number);
        Route::patch('users/{id}', [UserController::class, 'update'])->where('id', $number);
        Route::put('users/{id}/active', [UserController::class, 'setActive'])->where('id', $number);
    });
