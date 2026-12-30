<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PatientController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\AssistantController;
use App\Http\Controllers\Api\ClinicalNoteController;
use App\Http\Controllers\Api\MedicalRecordController;
use App\Http\Controllers\Api\BillingController;
use App\Http\Controllers\Api\ApprovalController;
use App\Http\Controllers\Api\QueueController;
use App\Http\Controllers\Api\ClinicSettingsController;
use App\Http\Middleware\EnsureUserIsActive;


Route::get('/test', function () {
    return response()->json([
        'message' => 'API MediCore funcionando'
    ]);
});
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware(['auth:sanctum', EnsureUserIsActive::class])->group(function () {

    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/clinic/public-profile', [ClinicSettingsController::class, 'publicProfile']);
    Route::get('/clinic/settings', [ClinicSettingsController::class, 'show'])->middleware('can:manage-clinic');
    Route::put('/clinic/settings', [ClinicSettingsController::class, 'update'])->middleware('can:manage-clinic');

    Route::post('/logout', [AuthController::class, 'logout']);

    Route::post('/assistant/messages', [AssistantController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/approvals', [ApprovalController::class, 'index']);
    Route::post('/approvals/{approval}/approve', [ApprovalController::class, 'approve']);
    Route::post('/approvals/{approval}/reject', [ApprovalController::class, 'reject']);
    Route::post('/appointments/{appointment}/payment-method-request', [ApprovalController::class, 'paymentMethod']);

    Route::apiResource('users', UserController::class)->only(['index', 'store', 'update'])->middleware('can:manage-users');

    Route::get('/appointment-doctors', [AppointmentController::class, 'doctors'])->middleware('can:manage-appointments');
    Route::get('/appointments', [AppointmentController::class, 'index'])->middleware('can:view-appointments');
    Route::get('/appointments/calendar', [AppointmentController::class, 'calendar'])->middleware('can:view-appointments');
    Route::post('/appointments', [AppointmentController::class, 'store'])->middleware('can:manage-appointments');
    Route::patch('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])->middleware('can:manage-appointments');
    Route::post('/appointments/{appointment}/check-in', [AppointmentController::class, 'checkIn'])->middleware('can:manage-appointments');
    Route::post('/appointments/{appointment}/no-show', [AppointmentController::class, 'noShow'])->middleware('can:manage-appointments');
    Route::get('/queue/doctor', [QueueController::class, 'doctor'])->middleware('can:medical-workspace');
    Route::post('/queue/doctor/call-next', [QueueController::class, 'callNext'])->middleware('can:medical-workspace');
    Route::post('/queue/doctor/close-without-attendance', [QueueController::class, 'closeWithoutAttendance'])->middleware('can:medical-workspace');
    Route::get('/queue/display', [QueueController::class, 'display'])->middleware('can:manage-appointments');
    Route::post('/reception/appointments/{appointment}/reissue-ticket', [QueueController::class, 'reissue'])->middleware('can:reception-billing');
    Route::get('/appointments/{appointment}/clinical-notes', [ClinicalNoteController::class, 'index'])->middleware('can:medical-workspace');
    Route::post('/appointments/{appointment}/clinical-notes', [ClinicalNoteController::class, 'store'])->middleware('can:medical-workspace');
    Route::post('/appointments/{appointment}/complete', [ClinicalNoteController::class, 'complete'])->middleware('can:medical-workspace');
    Route::get('/medical-records', [MedicalRecordController::class, 'index'])->middleware('can:medical-workspace');
    Route::get('/medical-records/{patient}', [MedicalRecordController::class, 'show'])->middleware('can:medical-workspace');
    Route::post('/medical-records/{patient}/entries', [MedicalRecordController::class, 'store'])->middleware('can:medical-workspace');
    Route::get('/finance/dashboard', [BillingController::class, 'dashboard'])->middleware('can:finance-workspace');
    Route::get('/reception/appointments', [BillingController::class, 'receptionAppointments'])->middleware('can:reception-billing');
    Route::put('/reception/appointments/{appointment}/charge', [BillingController::class, 'saveCharge'])->middleware('can:reception-billing');
    Route::post('/reception/appointments/{appointment}/charge/confirm', [BillingController::class, 'confirm'])->middleware('can:reception-billing');
    Route::put('/appointments/{appointment}', [AppointmentController::class, 'update'])->middleware('can:manage-appointments');

    Route::apiResource('patients', PatientController::class)
        ->middleware('can:access-patients');

});
