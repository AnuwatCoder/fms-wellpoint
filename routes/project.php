<?php

use App\Http\Controllers\CommunicationController;
use App\Http\Controllers\MemberPortalController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\ParticipationController;
use App\Http\Controllers\PointManagementController;
use App\Http\Controllers\ProjectAdminController;
use App\Http\Controllers\ProjectOperationsController;
use App\Http\Controllers\ProjectReportController;
use App\Http\Controllers\SystemManagementController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'throttle:90,1,wellpoint-project'])->group(function () {
    Route::controller(MemberPortalController::class)->group(function () {
        Route::get('health/statistics', 'health')->middleware('permission:dashboard.view')->name('health.index');
        Route::get('goals', 'health')->middleware('permission:profile.manage')->name('goals.index');
        Route::post('goals', 'goal')->middleware('permission:profile.manage')->name('goals.update');
        Route::get('points', 'points')->middleware('permission:points.view')->name('points.index');
        Route::get('calendar', 'calendar')->middleware('permission:activities.view')->name('calendar.index');
        Route::get('rules', 'rules')->middleware('permission:points.view')->name('rules.index');
        Route::get('privacy', 'privacy')->middleware('permission:profile.manage')->name('privacy.index');
        Route::post('privacy/consent', 'consent')->middleware(['permission:profile.manage', 'permission:leaderboard.view'])->name('privacy.consent');
        Route::post('privacy/deletion', 'deletion')->middleware('permission:profile.manage')->name('privacy.deletion');
    });
    Route::controller(CommunicationController::class)->group(function () {
        Route::get('announcements', 'announcements')->name('announcements.index');
        Route::get('tickets', 'tickets')->name('tickets.index');
        Route::post('tickets', 'submit')->middleware('throttle:5,1,support')->name('tickets.submit');
    });
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::controller(ProjectOperationsController::class)->group(function () {
            Route::get('dashboard', 'overview')->middleware('permission:reports.view')->name('overview');
            Route::get('departments', 'departments')->middleware('permission:departments.manage')->name('departments');
            Route::post('departments/{department?}', 'saveDepartment')->whereNumber('department')->middleware('permission:departments.manage')->name('departments.save');
            Route::get('risks', 'risks')->middleware('permission:fraud.review')->name('risks');
        });
        Route::controller(PointManagementController::class)->group(function () {
            Route::get('points', 'index')->middleware('permission:points.manage')->name('points');
            Route::post('points/{participant}', 'adjust')->whereNumber('participant')->middleware('permission:points.manage')->name('points.adjust');
            Route::get('point-rules', 'rules')->middleware('permission:settings.manage')->name('rules');
            Route::post('point-rules/{rule?}', 'saveRule')->whereNumber('rule')->middleware('permission:settings.manage')->name('rules.save');
        });
        Route::controller(CommunicationController::class)->group(function () {
            Route::get('tickets', 'tickets')->middleware('permission:users.manage')->name('tickets');
            Route::post('tickets/{ticket}', 'respond')->whereNumber('ticket')->middleware('permission:users.manage')->name('tickets.respond');
            Route::middleware('permission:settings.manage')->group(function () {
                Route::get('announcements', 'announcements')->name('announcements');
                Route::post('announcements/{announcement?}', 'saveAnnouncement')->whereNumber('announcement')->name('announcements.save');
                Route::get('broadcast', 'broadcast')->name('broadcast');
                Route::post('broadcast', 'send')->middleware('throttle:3,1,broadcast')->name('broadcast.send');
            });
        });
        Route::controller(ProjectReportController::class)->middleware('permission:reports.view')->group(function () {
            Route::get('reports', 'index')->name('reports');
            Route::get('reports/{format}', 'index')->whereIn('format', ['excel', 'print'])->middleware('permission:reports.export')->name('reports.export');
        });
        Route::controller(SystemManagementController::class)->group(function () {
            Route::middleware('permission:settings.manage')->group(function () {
                Route::get('settings', 'settings')->name('settings');
                Route::post('settings', 'saveSettings')->name('settings.save');
                Route::get('period', 'settings')->name('period');
                Route::post('period', 'savePeriod')->name('period.save');
            });
            Route::middleware('role:super-admin')->group(function () {
                Route::get('roles', 'roles')->name('roles');
                Route::post('roles/{participant}', 'assign')->whereNumber('participant')->name('roles.assign');
                Route::get('audit', 'audit')->name('audit');
                Route::get('privacy', 'privacy')->name('privacy');
                Route::post('privacy/{review}', 'resolve')->whereNumber('review')->name('privacy.resolve');
                Route::get('status', 'status')->name('status');
                Route::get('authentik', 'authentik')->name('authentik');
                Route::post('authentik', 'configure')->name('authentik.configure');
            });
        });
    });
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
        Route::post('activities/participations', 'participate')->middleware('permission:activities.manage')->name('project.participations.store');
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
