<?php

use App\Http\Controllers\StudentAssessmentController;
use App\Http\Controllers\StudentAttemptController;
use App\Http\Controllers\StudentAttendanceController;
use App\Http\Controllers\StudentAuthenticationController;
use App\Http\Controllers\StudentClassController;
use App\Http\Controllers\StudentMaterialController;
use App\Http\Controllers\StudentNotificationController;
use App\Http\Middleware\EnsureStudentToken;
use App\Http\Middleware\RecordStudentApiMetrics;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->middleware(RecordStudentApiMetrics::class)->group(function (): void {
    Route::post('/auth/login', [StudentAuthenticationController::class, 'login'])
        ->middleware('throttle:student-login')->name('auth.login');

    Route::middleware(['auth:sanctum', EnsureStudentToken::class, 'throttle:student-api'])->group(function (): void {
        Route::get('/me', [StudentAuthenticationController::class, 'profile'])->name('me');
        Route::post('/auth/logout', [StudentAuthenticationController::class, 'logout'])->name('auth.logout');
        Route::get('/classes', [StudentClassController::class, 'index'])->name('classes.index');
        Route::get('/classes/{learningClass}/subjects', [StudentClassController::class, 'subjects'])
            ->whereNumber('learningClass')->name('classes.subjects');
        Route::get('/classes/{learningClass}/materials', [StudentMaterialController::class, 'index'])
            ->whereNumber('learningClass')->name('classes.materials');
        Route::get('/materials/{material}', [StudentMaterialController::class, 'show'])
            ->whereNumber('material')->name('materials.show');
        Route::get('/materials/{material}/download', [StudentMaterialController::class, 'download'])
            ->whereNumber('material')->name('materials.download');
        Route::get('/classes/{learningClass}/assessments', [StudentAssessmentController::class, 'index'])
            ->whereNumber('learningClass')->name('classes.assessments');
        Route::get('/assessments/{assessment}', [StudentAssessmentController::class, 'show'])
            ->whereNumber('assessment')->name('assessments.show');
        Route::post('/assessments/{assessment}/attempts', [StudentAttemptController::class, 'start'])
            ->whereNumber('assessment')->name('attempts.start');
        Route::get('/attempts/{attempt}', [StudentAttemptController::class, 'show'])
            ->whereNumber('attempt')->name('attempts.show');
        Route::put('/attempts/{attempt}/answers', [StudentAttemptController::class, 'save'])
            ->whereNumber('attempt')->name('attempts.answers');
        Route::post('/attempts/{attempt}/submit', [StudentAttemptController::class, 'submit'])
            ->whereNumber('attempt')->name('attempts.submit');
        Route::get('/attempts/{attempt}/result', [StudentAttemptController::class, 'result'])
            ->whereNumber('attempt')->name('attempts.result');
        Route::get('/grades', [StudentAttemptController::class, 'grades'])->name('grades.index');
        Route::get('/attendance', StudentAttendanceController::class)->name('attendance.index');
        Route::get('/notifications', [StudentNotificationController::class, 'index'])->name('notifications.index');
        Route::patch('/notifications/{notification}/read', [StudentNotificationController::class, 'markRead'])
            ->whereNumber('notification')->name('notifications.read');
        Route::post('/classes/join', [StudentClassController::class, 'join'])->middleware('throttle:student-join')->name('classes.join');
    });
});
