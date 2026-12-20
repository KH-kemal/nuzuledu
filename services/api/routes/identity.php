<?php

use App\Http\Controllers\AcademicController;
use App\Http\Controllers\AccountPasswordController;
use App\Http\Controllers\GradeController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\LearningController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudyClassController;
use App\Http\Middleware\RequireActiveSession;
use Illuminate\Support\Facades\Route;

Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:identity-login');
Route::post('/forgot-password', [AccountPasswordController::class, 'requestLink'])->middleware('throttle:identity-reset');
Route::post('/reset-password', [AccountPasswordController::class, 'reset'])->middleware('throttle:identity-reset');

Route::get('site', [SettingsController::class, 'site']);
Route::get('site/logo', [SettingsController::class, 'logo']);
Route::middleware(['auth:web', RequireActiveSession::class])->group(function () {
    Route::patch('me/preferences', [SettingsController::class, 'preferences']);
    Route::controller(OverviewController::class)->group(function () {
        Route::get('search', 'search');
        Route::get('dashboard', 'dashboard');
        Route::get('monitoring', 'monitor');
        Route::get('calendar', 'calendar');
        Route::get('notifications', 'notices');
        Route::post('notifications/read', 'read');
        Route::patch('notifications/preferences', 'preferences');
    });
    Route::controller(AcademicController::class)->group(function () {
        Route::get('academic/{kind}', 'index');
        Route::get('academic/{id}/attachment', 'attachment')->whereNumber('id');
        Route::get('attendance/{id}/records', 'roster')->whereNumber('id');
        Route::get('attendance/records/{id}/proof', 'proof')->whereNumber('id');
        Route::post('student/attendance/{id}/{action}', 'participate')->whereNumber('id')->whereIn('action', ['check-in', 'requests']);
        Route::prefix('admin')->middleware('can:manage-students')->group(function () {
            Route::post('academic/{kind}', 'save');
            Route::delete('academic/{id}', 'archive')->whereNumber('id');
            Route::get('academic/{id}/history', 'history')->whereNumber('id');
            Route::post('attendance/{id}/{action}', 'control')->whereNumber('id')->whereIn('action', ['open', 'close']);
            Route::patch('attendance/records/{id}', 'review')->whereNumber('id');
        });
    });
    Route::controller(LearningController::class)->group(function () {
        Route::get('grades', 'grades');
        Route::get('learning', 'index');
        Route::get('learning/files/{id}', 'file')->whereNumber('id');
        Route::get('assignments/{id}/submissions', 'history')->whereNumber('id');
        Route::post('admin/learning/{kind}', 'save')->middleware('can:manage-students');
        Route::delete('admin/learning/{kind}/{id}', 'archive')->whereNumber('id')->middleware('can:manage-students');
        Route::put('student/materials/{id}/progress', 'progress')->whereNumber('id');
        Route::post('student/assignments/{id}/submissions', 'submit')->whereNumber('id')->middleware('throttle:30,1');
    });
    Route::post('/logout', [SessionController::class, 'destroy']);
    Route::get('/me', [ProfileController::class, 'show']);
    Route::patch('/me', [ProfileController::class, 'update']);
    Route::patch('/me/password', [AccountPasswordController::class, 'change'])->middleware('throttle:6,1');
    Route::get('/me/avatar', [ProfileController::class, 'avatar']);
    Route::post('/me/avatar', [ProfileController::class, 'uploadAvatar']);
    Route::delete('/me/avatar', [ProfileController::class, 'deleteAvatar']);

    Route::prefix('admin')->middleware('can:manage-students')->group(function () {
        Route::post('site', [SettingsController::class, 'update']);
        Route::post('students/import', [ImportController::class, 'import'])->middleware('throttle:15,1');
        Route::get('reports', [ReportController::class, 'index']);
        Route::post('reports', [ReportController::class, 'store'])->middleware('throttle:15,1');
        Route::get('reports/{id}/download', [ReportController::class, 'download'])->whereNumber('id');
        Route::post('reports/{id}/retry', [ReportController::class, 'retry'])->whereNumber('id')->middleware('throttle:15,1');
        Route::post('submissions/{id}/grade', [GradeController::class, 'draft'])->whereNumber('id');
        Route::post('grades/{id}/publish', [GradeController::class, 'publish'])->whereNumber('id');
        Route::get('/students', [StudentController::class, 'index']);
        Route::post('/students', [StudentController::class, 'store']);
        Route::get('/students/{id}', [StudentController::class, 'show'])->whereNumber('id');
        Route::patch('/students/{id}', [StudentController::class, 'update'])->whereNumber('id');
        Route::delete('/students/{id}', [StudentController::class, 'destroy'])->whereNumber('id');
        Route::post('/students/{id}/password-reset', [StudentController::class, 'requestReset'])->whereNumber('id')->middleware('throttle:10,1');
        Route::get('/classes', [StudyClassController::class, 'index']);
        Route::post('/classes', [StudyClassController::class, 'store']);
        Route::patch('/classes/{id}', [StudyClassController::class, 'update'])->whereNumber('id');
        Route::delete('/classes/{id}', [StudyClassController::class, 'destroy'])->whereNumber('id');
    });
});
