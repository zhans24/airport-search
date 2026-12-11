<?php

use App\Http\Controllers\Api\AirportController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/airports')->group(function () {
    Route::get('search', [AirportController::class, 'search']);
    Route::get('{code}', [AirportController::class, 'show'])->where('code', '[\pL\pN]{3,5}');
});
