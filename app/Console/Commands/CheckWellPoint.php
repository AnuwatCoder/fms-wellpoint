<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

final class CheckWellPoint extends Command
{
    protected $signature = 'wellpoint:health {--production : Require deployment settings and recent background activity}';

    protected $description = 'Check dependencies and print a non-sensitive JSON report for monitoring';

    public function handle(): int
    {
        $strict = (bool) $this->option('production');
        $checks = [];
        $counts = [];
        try {
            $checks['database'] = (int) DB::scalar('SELECT 1') === 1;
            $checks['schema'] = Schema::hasTable('roles') && Schema::hasTable('permissions') && Schema::hasTable('evidence_file_deletions')
                && Schema::hasColumn('step_evidences', 'evidence_removed_at') && Schema::hasColumn('activity_submissions', 'evidence_removed_at');
            if ($checks['schema']) {
                $counts['pending_reviews'] = DB::table('account_deletion_requests')->whereNull('resolved_at')->count();
                $counts['pending_files'] = DB::table('evidence_file_deletions')->count();
                $checks['file_cleanup'] = ! DB::table('evidence_file_deletions')->where('created_at', '<', now()->subMinutes(15))->exists();
                $checks['roles'] = DB::table('roles')->whereIn('name', ['staff', 'admin', 'super-admin'])->count() === 3;
            }
            if (config('queue.default') === 'database') {
                $jobs = DB::connection(config('queue.connections.database.connection'))->table(config('queue.connections.database.table'))
                    ->where('queue', config('queue.connections.database.queue'));
                $counts['queued'] = $jobs->count();
                $checks['queue_age'] = ! $jobs->where('available_at', '<', now()->subMinutes(5)->timestamp)->exists();
            }
            if (in_array(config('queue.failed.driver'), ['database', 'database-uuids'], true)) {
                $counts['failed_jobs'] = DB::connection(config('queue.failed.database'))->table(config('queue.failed.table'))->count();
                $checks['jobs'] = $counts['failed_jobs'] === 0;
            }
        } catch (Throwable) {
            $checks['database_access'] = false;
        }
        try {
            $key = 'wellpoint:check:'.Str::uuid();
            Cache::put($key, 'ok', 30);
            $checks['cache'] = Cache::pull($key) === 'ok';
            foreach (['scheduler' => 180, 'worker' => 180, 'progress' => 900] as $name => $seconds) {
                $beat = Cache::get("wellpoint:$name");
                $counts[$name.'_age_seconds'] = is_numeric($beat) ? now()->getTimestamp() - (int) $beat : null;
                if ($strict) {
                    $checks[$name] = is_numeric($beat) && abs(now()->getTimestamp() - (int) $beat) <= $seconds;
                }
            }
        } catch (Throwable) {
            $checks['cache'] = false;
        }
        $checks['private_storage'] = is_dir(storage_path('app/private')) && is_writable(storage_path('app/private'));
        $checks['assets'] = is_file(public_path('build/manifest.json'));
        if ($strict) {
            $checks['environment'] = app()->isProduction() && ! config('app.debug') && filled(config('app.key'));
            $checks['https'] = str_starts_with((string) config('app.url'), 'https://');
            $checks['session'] = config('session.secure') && config('session.encrypt') && config('session.http_only') && in_array(config('session.same_site'), ['lax', 'strict'], true);
            $checks['postgres'] = config('database.default') === 'pgsql';
            $checks['shared_cache'] = in_array(config('cache.default'), ['database', 'redis'], true);
            $checks['async_queue'] = in_array(config('queue.default'), ['database', 'redis', 'sqs'], true);
            $checks['bootstrap_disabled'] = blank(config('wellpoint.bootstrap_super_admin.password'));
            $checks['mailer'] = ! in_array(config('mail.default'), ['array', 'log'], true);
            $checks['vapid'] = filled(config('wellpoint.vapid.publicKey')) && filled(config('wellpoint.vapid.privateKey')) && filled(config('wellpoint.vapid.subject'));
            $checks['retention'] = filter_var(config('wellpoint.evidence.retention_days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 36500]]) !== false;
            $checks['compiled'] = app()->configurationIsCached() && app()->routesAreCached() && ! is_file(public_path('hot'));
        }
        $ok = ! in_array(false, $checks, true);
        $this->line(json_encode(compact('ok', 'checks', 'counts'), JSON_THROW_ON_ERROR));

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
