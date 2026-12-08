<?php

use App\Http\Controllers\Api\V1\MeController;
use App\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\Route;

// Transport-Schranke (HTTPS, LAN/Tailscale) ist global registriert, siehe bootstrap/app.php.
Route::prefix('v1')->middleware(['auth:sanctum', SetLocale::class])->group(function () {
    Route::get('me', MeController::class);
});
