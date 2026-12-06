<?php

use App\Http\Controllers\SwitchHouseController;
use App\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::post('/admin/house/switch', SwitchHouseController::class)
    ->middleware(['auth', SetLocale::class])
    ->name('pms.house.switch');
