<?php

use App\Http\Controllers\PaymentLinkController;
use Illuminate\Support\Facades\Route;

Route::get('/payment-links', [PaymentLinkController::class, 'index']);
Route::post('/payment-links', [PaymentLinkController::class, 'store']);
Route::post('/payment-links/{id}/cancel', [PaymentLinkController::class, 'cancel']);
Route::post('/payment-links/{id}/simulate-payment', [PaymentLinkController::class, 'simulatePayment']);
