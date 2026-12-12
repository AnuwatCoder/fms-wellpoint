<?php

use App\Jobs\RecordWorkerHeartbeat;
use App\Models\User;
use App\Services\ChallengeService;
use App\Services\EvidenceLifecycle;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('wellpoint:progress', function (ChallengeService $service) {
    User::query()->where('status', 'active')->select('id')->eachById(
        function (User $user) use ($service): void {
            $service->refresh($user->id);
        }
    );
    Cache::put('wellpoint:progress', now()->timestamp, 3600);
})->purpose('Refresh group challenge progress and newly configured achievements');

Schedule::command('wellpoint:progress')->everyFiveMinutes()->withoutOverlapping();

Schedule::call(function (): void {
    Cache::put('wellpoint:scheduler', now()->timestamp, 600);
    RecordWorkerHeartbeat::dispatch();
})->name('wellpoint:heartbeat')->everyMinute()->onOneServer();

Artisan::command('wellpoint:purge-files', function (EvidenceLifecycle $lifecycle) {
    return $lifecycle->drain() === 0 ? 0 : 1;
})->purpose('Retry deletion of detached private evidence files');

Schedule::command('wellpoint:purge-files')->everyFiveMinutes()->withoutOverlapping();
if (filled(config('wellpoint.evidence.retention_days'))) {
    Schedule::command('wellpoint:prune-evidence --apply')->timezone(config('wellpoint.display_timezone'))->dailyAt('02:15')->withoutOverlapping();
}
