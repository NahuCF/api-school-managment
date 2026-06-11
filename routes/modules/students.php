<?php

use App\Http\Controllers\AuthorizedPickupController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\GuardianController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\StudentController;
use Illuminate\Support\Facades\Route;

Route::get('/students', [StudentController::class, 'index']);
Route::post('/students', [StudentController::class, 'store']);
Route::get('/students/{id}', [StudentController::class, 'show']);
Route::put('/students/{id}', [StudentController::class, 'update']);

Route::get('/families', [FamilyController::class, 'index']);

Route::post('/guardians', [GuardianController::class, 'store']);
Route::put('/guardians/{id}', [GuardianController::class, 'update']);
Route::post('/guardians/{id}/students', [GuardianController::class, 'attachStudent']);

Route::post('/students/{studentId}/pickups', [AuthorizedPickupController::class, 'store']);
Route::delete('/pickups/{id}', [AuthorizedPickupController::class, 'destroy']);

Route::get('/students/{studentId}/incidents', [IncidentController::class, 'index']);
Route::post('/students/{studentId}/incidents', [IncidentController::class, 'store']);
