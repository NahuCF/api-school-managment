<?php

use App\Http\Controllers\CajaSessionController;
use App\Http\Controllers\PaymentController;
use Illuminate\Support\Facades\Route;

Route::post('/caja/sessions', [CajaSessionController::class, 'store']);
Route::get('/caja/sessions', [CajaSessionController::class, 'index']);
Route::get('/caja/sessions/current', [CajaSessionController::class, 'current']);
Route::post('/caja/sessions/{cajaSessionId}/close', [CajaSessionController::class, 'close']);

Route::post('/payments', [PaymentController::class, 'store']);
Route::get('/payments', [PaymentController::class, 'index']);
Route::get('/payments/{paymentId}', [PaymentController::class, 'show']);
Route::get('/payments/{paymentId}/receipt', [PaymentController::class, 'receipt']);
Route::post('/payments/{paymentId}/refund', [PaymentController::class, 'refund']);
