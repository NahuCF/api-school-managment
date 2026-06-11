<?php

use App\Http\Controllers\CfdiController;
use App\Http\Controllers\FiscalSettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/cfdi', [CfdiController::class, 'index']);
Route::post('/cfdi', [CfdiController::class, 'store']);
Route::post('/cfdi/{id}/stamp', [CfdiController::class, 'stamp']);
Route::post('/cfdi/{id}/cancel', [CfdiController::class, 'cancel']);
Route::get('/cfdi/{id}/xml', [CfdiController::class, 'xml']);

Route::get('/settings/fiscal', [FiscalSettingsController::class, 'show']);
Route::put('/settings/fiscal', [FiscalSettingsController::class, 'update'])->middleware('role:admin');
Route::post('/settings/fiscal/csd', [FiscalSettingsController::class, 'uploadCsd'])->middleware('role:admin');
