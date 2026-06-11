<?php

use App\Http\Controllers\ChargeConceptController;
use App\Http\Controllers\ChargeController;
use App\Http\Controllers\FeeScheduleController;
use App\Http\Controllers\LateFeeRuleController;
use App\Http\Controllers\PaymentPlanController;
use App\Http\Controllers\ScholarshipController;
use Illuminate\Support\Facades\Route;

Route::get('/billing/concepts', [ChargeConceptController::class, 'index']);
Route::post('/billing/concepts', [ChargeConceptController::class, 'store']);
Route::put('/billing/concepts/{id}', [ChargeConceptController::class, 'update']);
Route::delete('/billing/concepts/{id}', [ChargeConceptController::class, 'destroy']);

Route::get('/billing/fee-schedules', [FeeScheduleController::class, 'index']);
Route::post('/billing/fee-schedules', [FeeScheduleController::class, 'store']);
Route::put('/billing/fee-schedules/{id}', [FeeScheduleController::class, 'update']);
Route::delete('/billing/fee-schedules/{id}', [FeeScheduleController::class, 'destroy']);

Route::get('/billing/scholarships', [ScholarshipController::class, 'index']);
Route::post('/billing/scholarships', [ScholarshipController::class, 'store']);
Route::put('/billing/scholarships/{id}', [ScholarshipController::class, 'update']);
Route::delete('/billing/scholarships/{id}', [ScholarshipController::class, 'destroy']);

Route::get('/billing/late-fee-rules', [LateFeeRuleController::class, 'index']);
Route::post('/billing/late-fee-rules', [LateFeeRuleController::class, 'store']);
Route::put('/billing/late-fee-rules/{id}', [LateFeeRuleController::class, 'update']);
Route::delete('/billing/late-fee-rules/{id}', [LateFeeRuleController::class, 'destroy']);

Route::get('/charges', [ChargeController::class, 'index']);
Route::post('/charges', [ChargeController::class, 'store']);
Route::post('/charges/{id}/cancel', [ChargeController::class, 'cancel']);
Route::get('/students/{id}/statement', [ChargeController::class, 'statement']);

Route::get('/payment-plans', [PaymentPlanController::class, 'index']);
Route::post('/payment-plans', [PaymentPlanController::class, 'store']);
