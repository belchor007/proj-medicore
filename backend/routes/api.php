<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PatientController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\AssistantController;
use App\Http\Controllers\Api\ClinicalNoteController;
use App\Http\Controllers\Api\MedicalRecordController;
use App\Http\Middleware\EnsureUserIsActive;


Route::get('/test', function () {
    return response()->json([
        'message' => 'API MediCore funcionando'
    ]);
});
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware(['auth:sanctum', EnsureUserIsActive::class])->group(function () {

    Route::get('/me', [AuthController::class, 'me']);

    Route::post('/logout', [AuthController::class, 'logout']);

    Route::post('/assistant/messages', [AssistantController::class, 'store'])->middleware('throttle:10,1');

    Route::apiResource('users', UserController::class)->only(['index', 'store', 'update'])->middleware('can:manage-users');

    Route::get('/appointment-doctors', [AppointmentController::class, 'doctors'])->middleware('can:manage-appointments');
    Route::get('/appointments', [AppointmentController::class, 'index'])->middleware('can:view-appointments');
    Route::get('/appointments/calendar', [AppointmentController::class, 'calendar'])->middleware('can:view-appointments');
    Route::post('/appointments', [AppointmentController::class, 'store'])->middleware('can:manage-appointments');
    Route::patch('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])->middleware('can:manage-appointments');
    Route::post('/appointments/{appointment}/check-in', [AppointmentController::class, 'checkIn'])->middleware('can:manage-appointments');
    Route::get('/appointments/{appointment}/clinical-notes', [ClinicalNoteController::class, 'index'])->middleware('can:medical-workspace');
    Route::post('/appointments/{appointment}/clinical-notes', [ClinicalNoteController::class, 'store'])->middleware('can:medical-workspace');
    Route::post('/appointments/{appointment}/complete', [ClinicalNoteController::class, 'complete'])->middleware('can:medical-workspace');
    Route::get('/medical-records', [MedicalRecordController::class, 'index'])->middleware('can:medical-workspace');
    Route::get('/medical-records/{patient}', [MedicalRecordController::class, 'show'])->middleware('can:medical-workspace');
    Route::post('/medical-records/{patient}/entries', [MedicalRecordController::class, 'store'])->middleware('can:medical-workspace');
    Route::put('/appointments/{appointment}', [AppointmentController::class, 'update'])->middleware('can:manage-appointments');

    Route::apiResource('patients', PatientController::class)
        ->middleware('can:access-patients');

});
