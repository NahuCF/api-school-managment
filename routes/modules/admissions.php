<?php

use App\Http\Controllers\InterviewController;
use App\Http\Controllers\LeadController;
use Illuminate\Support\Facades\Route;

Route::get('/admissions/leads', [LeadController::class, 'index']);
Route::post('/admissions/leads', [LeadController::class, 'store']);
Route::put('/admissions/leads/{id}', [LeadController::class, 'update']);
Route::delete('/admissions/leads/{id}', [LeadController::class, 'destroy']);
Route::post('/admissions/leads/{id}/status', [LeadController::class, 'status']);

Route::get('/admissions/interviews', [InterviewController::class, 'index']);
Route::post('/admissions/leads/{id}/interviews', [InterviewController::class, 'store']);
Route::put('/admissions/interviews/{id}', [InterviewController::class, 'update']);
