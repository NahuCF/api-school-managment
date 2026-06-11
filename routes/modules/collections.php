<?php

use App\Http\Controllers\CollectionsController;
use App\Http\Controllers\ReminderRuleController;
use App\Http\Controllers\WaMessageController;
use App\Http\Controllers\WaTemplateController;
use Illuminate\Support\Facades\Route;

Route::get('/collections/aging', [CollectionsController::class, 'aging']);
Route::get('/collections/delinquent', [CollectionsController::class, 'delinquent']);
Route::post('/collections/remind', [CollectionsController::class, 'remind'])
    ->middleware('role:admin,secretary');

Route::get('/collections/reminder-rules', [ReminderRuleController::class, 'index']);
Route::post('/collections/reminder-rules', [ReminderRuleController::class, 'store']);
Route::put('/collections/reminder-rules/{reminderRuleId}', [ReminderRuleController::class, 'update']);
Route::delete('/collections/reminder-rules/{reminderRuleId}', [ReminderRuleController::class, 'destroy']);

Route::get('/wa/templates', [WaTemplateController::class, 'index']);
Route::post('/wa/templates', [WaTemplateController::class, 'store']);
Route::put('/wa/templates/{templateId}', [WaTemplateController::class, 'update']);
Route::delete('/wa/templates/{templateId}', [WaTemplateController::class, 'destroy']);

Route::get('/wa/messages', [WaMessageController::class, 'index']);
