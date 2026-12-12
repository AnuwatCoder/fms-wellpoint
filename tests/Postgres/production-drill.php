<?php

// Disposable migration, query-plan, read-load and restore check. No application data is copied.
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Process\Process;

$_ENV['CACHE_STORE'] = $_SERVER['CACHE_STORE'] = 'array';
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function requireDrill(bool $pass, string $reason): void
{
    if (! $pass) {
        throw new RuntimeException($reason);
    }
}

// Use only the PostgreSQL maintenance database to create and drop disposable databases.
requireDrill(! $app->configurationIsCached(), 'Use an uncached local test environment.');
config(['database.connections.pgsql.database' => 'postgres', 'database.connections.pgsql.url' => null]);
DB::purge('pgsql');
$admin = DB::connection('pgsql');
$cfg = $admin->getConfig();
unset($cfg['name'], $cfg['read'], $cfg['write']);
$allowControl = true;
$admin->beforeExecuting(static function () use (&$allowControl): void {
    requireDrill($allowControl, 'Application database access blocked during drill');
});
requireDrill($app->environment('local', 'testing') && in_array($cfg['host'], ['127.0.0.1', 'localhost', '::1'], true), 'Requires a local PostgreSQL instance.');
requireDrill($admin->scalar('SELECT current_database()') === 'postgres', 'Incorrect maintenance database');
$prefix = 'wp_drill_'.bin2hex(random_bytes(8));
$dir = sys_get_temp_dir().'/'.$prefix;
requireDrill(mkdir($dir, 0700), 'Cannot create temporary directory');
$created = [];
$bin = getenv('PG_BIN') ?: (is_executable('/opt/homebrew/opt/libpq/bin/pg_dump') ? '/opt/homebrew/opt/libpq/bin' : '');
$run = static function (string $program, array $args) use ($cfg, $bin, $dir): string {
    $executable = $bin && str_starts_with($program, 'pg') ? "$bin/$program" : $program;
    $env = ['PGHOST' => $cfg['host'], 'PGPORT' => (string) $cfg['port'], 'PGUSER' => $cfg['username'], 'PGPASSWORD' => (string) $cfg['password'], 'PGSERVICE' => false, 'PGHOSTADDR' => false, 'LC_ALL' => 'C'];
    $process = new Process([$executable, ...$args], $dir, $env);
    $process->setTimeout(120);
    $process->mustRun();

    return $process->getOutput();
};

try {
    foreach (['source', 'restore'] as $key) {
        $name = $prefix.'_'.$key;
        $admin->statement("CREATE DATABASE $name TEMPLATE template0");
        $created[$key] = $name;
        config(["database.connections.$key" => [...$cfg, 'url' => null, 'database' => $name]]);
        requireDrill(DB::connection($key)->scalar('SELECT current_database()') === $name, 'Unexpected database');
    }
    $allowControl = false;
    DB::setDefaultConnection('source');
    requireDrill(DB::connection()->getName() === 'source' && DB::scalar('SELECT current_database()') === $created['source'], 'Incorrect migration connection');
    config(['cache.default' => 'array', 'queue.default' => 'database', 'queue.connections.database.connection' => 'source', 'session.driver' => 'array']);
    requireDrill(Artisan::call('migrate', ['--database' => 'source', '--force' => true]) === 0, Artisan::output());
    app(PermissionRegistrar::class)->initializeCache();
    (new RolePermissionSeeder)->run();
    $db = DB::connection('source');
    $db->statement("INSERT INTO users(name,email,password) SELECT 'Test '||i,'member'||i||'@example.invalid','disabled' FROM generate_series(1,1000) i");
    $db->statement('INSERT INTO point_wallets(user_id,available_points,lifetime_earned_points) SELECT id,30,30 FROM users');
    $db->statement('INSERT INTO step_records(user_id,activity_date,total_steps,verified_steps)
        SELECT id, current_date-i, 3200, 3200 FROM users CROSS JOIN generate_series(0,29) i');
    $db->statement("INSERT INTO point_transactions(point_wallet_id,user_id,type,amount,balance_after,idempotency_key,activity_date,effective_at)
        SELECT id,user_id,'earn',1,30-i,gen_random_uuid(),current_date-i,now() FROM point_wallets CROSS JOIN generate_series(0,29) i");

    $file = 'step-evidences/1/2027-01/test.jpg';
    mkdir("$dir/private/".dirname($file), 0700, true);
    file_put_contents("$dir/private/$file", random_bytes(2048));
    $db->table('step_evidences')->insert(['user_id' => 1, 'provider' => 'other', 'evidence_date' => today(), 'confirmed_steps' => 3200, 'file_path' => $file, 'file_sha256' => hash_file('sha256', "$dir/private/$file")]);

    config(['cache.default' => 'database', 'cache.stores.database.connection' => 'source', 'queue.failed.database' => 'source']);
    Cache::forgetDriver('database');
    // Run only the in-process heartbeat callback. Never launch other scheduled commands.
    $heartbeat = collect(app(Schedule::class)->events())->sole(fn ($event) => $event->description === 'wellpoint:heartbeat');
    $heartbeat->run($app);
    requireDrill(Cache::has('wellpoint:scheduler'), 'Scheduler heartbeat missing');
    requireDrill($db->table('jobs')->count() === 1, 'Heartbeat not queued');
    requireDrill(Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1]) === 0, Artisan::output());
    requireDrill(Cache::has('wellpoint:worker') && ! $db->table('jobs')->exists(), 'Heartbeat not consumed');
    echo "PASS migration, scheduler heartbeat, database cache and queue\n";
    $db->statement('ANALYZE point_transactions, step_records, point_wallets');
    $queries = [
        'points' => "SELECT sum(amount) FROM point_transactions WHERE user_id=:member AND activity_date=current_date AND type IN ('earn','bonus','adjustment')",
        'steps' => 'SELECT activity_date,verified_steps FROM step_records WHERE user_id=:member AND activity_date>=current_date-29 ORDER BY activity_date',
        'balance' => 'SELECT available_points FROM point_wallets WHERE user_id=:member',
    ];
    foreach ($queries as $label => $sql) {
        $plan = $db->scalar('EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) '.str_replace(':member', '50', $sql));
        $details = json_decode($plan, true, flags: JSON_THROW_ON_ERROR)[0];
        preg_match_all('/"Index Name":\s*"([^"]+)"/', $plan, $matches);
        echo $label.' '.json_encode(['indexes' => $matches[1], 'execution_ms' => $details['Execution Time']]).PHP_EOL;
    }
    file_put_contents("$dir/read.sql", "\\set member random(1, 1000)\n".implode(";\n", $queries).";\n");
    $load = $run('pgbench', ['-n', '-c', '8', '-j', '2', '-t', '100', '-f', 'read.sql', $created['source']]);
    echo $load;
    requireDrill((bool) preg_match('/actually processed:\s*800\/800/', $load), 'Read workload incomplete');

    $run('pg_dump', ['--format=custom', '--no-owner', '--no-privileges', '-f', 'snapshot.dump', $created['source']]);
    $run('tar', ['-czf', 'images.tgz', 'private']);
    $started = microtime(true);
    $run('pg_restore', ['--exit-on-error', '--no-owner', '--no-privileges', '-d', $created['restore'], 'snapshot.dump']);
    mkdir("$dir/recovered", 0700);
    $run('tar', ['-xzf', 'images.tgz', '-C', 'recovered']);
    $restore = DB::connection('restore');
    foreach (['migrations', 'roles', 'permissions', 'users', 'point_wallets', 'point_transactions', 'step_records', 'step_evidences'] as $table) {
        $digest = "SELECT md5(string_agg(md5(row_to_json(t)::text),'' ORDER BY id)) FROM $table t";
        requireDrill($db->scalar($digest) === $restore->scalar($digest), "Restore mismatch in $table");
    }
    requireDrill((int) $restore->scalar('SELECT count(*) FROM point_wallets w WHERE w.available_points <> (SELECT sum(amount) FROM point_transactions t WHERE t.point_wallet_id=w.id)') === 0, 'Ledger mismatch');
    $evidence = $restore->table('step_evidences')->sole();
    requireDrill(hash_file('sha256', "$dir/recovered/private/".$evidence->file_path) === $evidence->file_sha256, 'Evidence checksum mismatch');
    echo 'PASS restore, checksums and wallet reconciliation '.round(microtime(true) - $started, 2)."s\n";

    if (in_array('--suite', $argv, true)) {
        // Only after all cross-checks, reuse the disposable source for RefreshDatabase.
        DB::purge('source');
        $suite = new Process([PHP_BINARY, 'vendor/bin/phpunit', '--stop-on-error', '--stop-on-failure'], base_path(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_URL' => '',
            'DB_HOST' => $cfg['host'], 'DB_PORT' => (string) $cfg['port'],
            'DB_USERNAME' => $cfg['username'], 'DB_PASSWORD' => (string) $cfg['password'],
            'WELLPOINT_DRILL_DB' => $created['source'], 'DB_DATABASE' => $created['source'],
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array', 'VAPID_PRIVATE_KEY' => '',
        ]);
        $suite->setTimeout(180);
        $suite->mustRun();
        echo $suite->getOutput();
    }
} finally {
    $allowControl = true;
    DB::setDefaultConnection('pgsql');
    foreach ($created as $key => $name) {
        DB::purge($key);
        $admin->statement("DROP DATABASE $name");
    }
    File::deleteDirectory($dir);
}
