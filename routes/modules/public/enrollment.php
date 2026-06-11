<?php

use App\Http\Controllers\PublicEnrollmentController;
use Illuminate\Support\Facades\Route;

Route::get('/enroll/{token}', [PublicEnrollmentController::class, 'show']);
Route::post('/enroll/{token}/form', [PublicEnrollmentController::class, 'submitForm']);
Route::post('/enroll/{token}/documents', [PublicEnrollmentController::class, 'uploadDocument']);
Route::post('/enroll/{token}/accept-contract', [PublicEnrollmentController::class, 'acceptContract']);
