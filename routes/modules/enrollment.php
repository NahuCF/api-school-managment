<?php

use App\Http\Controllers\EnrollmentCampaignController;
use Illuminate\Support\Facades\Route;

Route::get('/enrollment/campaigns', [EnrollmentCampaignController::class, 'index']);
Route::post('/enrollment/campaigns', [EnrollmentCampaignController::class, 'store']);
Route::put('/enrollment/campaigns/{id}', [EnrollmentCampaignController::class, 'update']);
Route::post('/enrollment/campaigns/{id}/activate', [EnrollmentCampaignController::class, 'activate']);
Route::post('/enrollment/campaigns/{id}/close', [EnrollmentCampaignController::class, 'close']);
Route::post('/enrollment/campaigns/{id}/offers', [EnrollmentCampaignController::class, 'createOffers']);
Route::get('/enrollment/campaigns/{id}/funnel', [EnrollmentCampaignController::class, 'funnel']);
Route::post('/enrollment/offers/{id}/remind', [EnrollmentCampaignController::class, 'remind']);
