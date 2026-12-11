<?php

use App\Http\Controllers\EvidenceExportController;
use App\Http\Controllers\StepEvidenceFileController;
use App\Http\Controllers\WalkingSessionController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

    Route::livewire('steps/evidence', 'pages::steps.evidence')
        ->middleware('permission:steps.submit')
        ->name('steps.evidence');

    Route::livewire('steps/walking', 'pages::steps.walking')
        ->middleware('permission:steps.submit')
        ->name('steps.walking');

    Route::post('steps/walking-sessions', [WalkingSessionController::class, 'store'])
        ->middleware(['permission:steps.submit', 'throttle:30,1'])
        ->name('steps.walking-sessions.store');

    Route::get('steps/evidence/{evidence}/file', StepEvidenceFileController::class)
        ->whereNumber('evidence')
        ->name('steps.evidence.file');

    Route::livewire('leaderboard', 'pages::leaderboard')
        ->middleware('permission:leaderboard.view')
        ->name('leaderboard');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::livewire('evidences', 'pages::admin.evidences')
            ->middleware('permission:evidences.review')
            ->name('evidences');

        Route::get('evidences/export', EvidenceExportController::class)
            ->middleware('permission:reports.export')
            ->name('evidences.export');
    });
});

require __DIR__.'/settings.php';
