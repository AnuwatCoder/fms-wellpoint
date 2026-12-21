<?php

use App\Http\Controllers\AdminAssistantController;
use App\Http\Controllers\AiAdminController;
use App\Http\Controllers\AuthentikSessionController;
use App\Http\Controllers\EvidenceExportController;
use App\Http\Controllers\HealthProfileController;
use App\Http\Controllers\MemberCoachController;
use App\Http\Controllers\OfflineController;
use App\Http\Controllers\ParticipantController;
use App\Http\Controllers\SmartOcrController;
use App\Http\Controllers\StepEvidenceFileController;
use App\Http\Middleware\EnsureHealthProfileIsComplete;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');
Route::view('privacy-notice', 'privacy-notice')->name('privacy.notice');

Route::middleware(['guest', 'throttle:20,1'])
    ->controller(AuthentikSessionController::class)
    ->group(function () {
        Route::get('login', 'create')->name('login');
        Route::post('auth/demo', 'demo')->name('auth.demo');
        Route::get('register', 'redirect')->name('register');
        Route::get('auth/authentik/redirect', 'redirect')->name('authentik.redirect');
        Route::get('auth/callback', 'callback')->name('authentik.callback');
        Route::get('auth/authentik/logged-out', 'loggedOut')->name('authentik.logged-out');
    });

Route::post('logout', [AuthentikSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::view('email/verify', 'pages::auth.authentik-identity-refresh')
    ->middleware('auth')
    ->name('verification.notice');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('settings/health-profile', [HealthProfileController::class, 'edit'])->name('health-profile.edit');
    Route::put('settings/health-profile', [HealthProfileController::class, 'update'])->name('health-profile.update');
});

Route::middleware(['auth', 'verified', EnsureHealthProfileIsComplete::class])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

    Route::prefix('pwa')->name('pwa.')->controller(OfflineController::class)
        ->middleware(['permission:dashboard.view', 'throttle:60,1,offline'])->group(function () {
            Route::get('snapshot', 'snapshot')->name('snapshot');
            Route::post('evidence', 'evidence')->middleware('permission:steps.submit')->name('evidence');
        });

    Route::prefix('coach')->name('coach.')->middleware('permission:dashboard.view')->group(function () {
        Route::get('/', [MemberCoachController::class, 'index'])->name('index');
        Route::post('advice', [MemberCoachController::class, 'advice'])->middleware('throttle:3,1,member-coach')->name('advice');
        Route::post('goal', [MemberCoachController::class, 'goal'])->middleware(['permission:profile.manage', 'throttle:10,1,member-goal'])->name('goal');
    });

    Route::livewire('steps/evidence', 'pages::steps.evidence')
        ->middleware('permission:steps.submit')
        ->name('steps.evidence');

    Route::post('steps/smart-ocr', SmartOcrController::class)
        ->middleware(['permission:steps.submit', 'throttle:3,1,smart-ocr'])
        ->name('steps.smart-ocr');

    Route::get('steps/evidence/{evidence}/file', StepEvidenceFileController::class)
        ->whereNumber('evidence')
        ->middleware('signed')
        ->name('steps.evidence.file');

    Route::livewire('leaderboard', 'pages::leaderboard')
        ->middleware('permission:leaderboard.view')
        ->name('leaderboard');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::middleware('permission:users.manage')->controller(ParticipantController::class)->group(function () {
            Route::get('participants', 'index')->name('participants.index');
            Route::patch('participants/{participant}', 'update')->whereNumber('participant')->name('participants.update');
        });

        Route::prefix('assistant')->name('assistant.')->controller(AdminAssistantController::class)
            ->middleware('throttle:10,1,admin-assistant')->group(function () {
                Route::post('steps/{evidence}', 'steps')->whereNumber('evidence')->middleware('permission:evidences.review')->name('steps');
                Route::post('submissions/{submission}', 'submission')->whereNumber('submission')->middleware('permission:activities.manage')->name('submission');
                Route::post('activities', 'activity')->middleware('permission:activities.manage')->name('activities');
                Route::post('challenges', 'challenge')->middleware('permission:challenges.manage')->name('challenges');
            });

        Route::middleware('role:super-admin')->group(function () {
            Route::get('ai', [AiAdminController::class, 'index'])->name('ai.index');
            Route::post('ai/test', [AiAdminController::class, 'test'])->middleware('throttle:3,1,ai-test')->name('ai.test');
        });

        Route::livewire('evidences', 'pages::admin.evidences')
            ->middleware('permission:evidences.review')
            ->name('evidences');

        Route::get('evidences/export', EvidenceExportController::class)
            ->middleware('permission:reports.export')
            ->name('evidences.export');
    });
});

Route::middleware(EnsureHealthProfileIsComplete::class)->group(function () {
    require __DIR__.'/settings.php';
    require __DIR__.'/project.php';
});
