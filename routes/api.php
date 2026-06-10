<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);

foreach (glob(__DIR__.'/modules/public/*.php') as $file) {
    require $file;
}

Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    foreach (glob(__DIR__.'/modules/*.php') as $file) {
        require $file;
    }
});
