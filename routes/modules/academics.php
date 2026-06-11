<?php

use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\GradeController;
use App\Http\Controllers\SchoolEventController;
use App\Http\Controllers\SubjectController;
use Illuminate\Support\Facades\Route;

Route::get('/academics/subjects', [SubjectController::class, 'index']);
Route::post('/academics/subjects', [SubjectController::class, 'store'])->middleware('role:admin');
Route::put('/academics/subjects/{id}', [SubjectController::class, 'update'])->middleware('role:admin');
Route::delete('/academics/subjects/{id}', [SubjectController::class, 'destroy'])->middleware('role:admin');

Route::get('/academics/attendance', [AttendanceController::class, 'roster']);
Route::post('/academics/attendance', [AttendanceController::class, 'store'])->middleware('role:admin,secretary,teacher');
Route::get('/academics/students/{studentId}/attendance', [AttendanceController::class, 'studentHistory']);

Route::get('/academics/grades', [GradeController::class, 'roster']);
Route::post('/academics/grades', [GradeController::class, 'store'])->middleware('role:admin,teacher');
Route::get('/academics/students/{studentId}/boleta', [GradeController::class, 'boleta']);

Route::get('/academics/assignments', [AssignmentController::class, 'index']);
Route::post('/academics/assignments', [AssignmentController::class, 'store'])->middleware('role:admin,teacher');
Route::put('/academics/assignments/{id}', [AssignmentController::class, 'update'])->middleware('role:admin,teacher');
Route::delete('/academics/assignments/{id}', [AssignmentController::class, 'destroy'])->middleware('role:admin,teacher');

Route::get('/academics/events', [SchoolEventController::class, 'index']);
Route::post('/academics/events', [SchoolEventController::class, 'store'])->middleware('role:admin,secretary');
Route::put('/academics/events/{id}', [SchoolEventController::class, 'update'])->middleware('role:admin,secretary');
Route::delete('/academics/events/{id}', [SchoolEventController::class, 'destroy'])->middleware('role:admin,secretary');
