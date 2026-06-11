<?php

use App\Http\Controllers\ImportController;
use Illuminate\Support\Facades\Route;

Route::get('/imports', [ImportController::class, 'index']);
Route::post('/imports', [ImportController::class, 'store']);
Route::get('/imports/{import}', [ImportController::class, 'show']);
Route::put('/imports/{import}/mapping', [ImportController::class, 'mapping']);
Route::post('/imports/{import}/validate', [ImportController::class, 'validateImport']);
Route::post('/imports/{import}/commit', [ImportController::class, 'commit']);
