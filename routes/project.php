<?php

use App\Http\Controllers\NoticeController;
use App\Http\Controllers\ParticipationController;
use App\Http\Controllers\ProjectAdminController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'throttle:90,1,wellpoint-project'])->group(function () {
    Route::controller(ParticipationController::class)->group(function () {
        Route::get('activities', 'activities')->middleware('permission:activities.view')->name('activities.index');
        Route::post('activities/{activity}', 'submit')->whereNumber('activity')->middleware('permission:activities.submit')->name('activities.submit');
        Route::get('activities/files/{submission}', 'file')->whereNumber('submission')->middleware('signed')->name('activities.file');
        Route::get('challenges', 'challenges')->middleware('permission:challenges.view')->name('challenges.index');
        Route::post('challenges/refresh', 'refresh')->middleware(['permission:challenges.view', 'throttle:10,1,wellpoint-refresh'])->name('challenges.refresh');
        Route::post('challenges/{challenge}', 'join')->whereNumber('challenge')->middleware('permission:challenges.join')->name('challenges.join');
        Route::get('rewards', 'rewards')->middleware('permission:rewards.view')->name('rewards.index');
        Route::post('rewards/{reward}', 'redeem')->whereNumber('reward')->middleware('permission:rewards.redeem')->name('rewards.redeem');
    });
    Route::prefix('admin/project')->controller(ProjectAdminController::class)->group(function () {
        Route::post('review/{submission}', 'review')->whereNumber('submission')->middleware('permission:activities.manage')->name('project.review');
        Route::post('rewards/collect', 'collect')->middleware('permission:rewards.manage')->name('project.collect');
        Route::get('{section}', 'index')->name('project.admin');
        Route::post('{section}/{id?}', 'save')->whereNumber('id')->name('project.save');
    });
    Route::prefix('notifications')->controller(NoticeController::class)->group(function () {
        Route::get('/', 'index')->name('notices.index');
        Route::post('read', 'read')->name('notices.read');
        Route::post('preferences', 'preferences')->name('notices.preferences');
        Route::post('subscription', 'subscribe')->name('notices.subscribe');
        Route::delete('subscription', 'unsubscribe')->name('notices.unsubscribe');
    });
});
