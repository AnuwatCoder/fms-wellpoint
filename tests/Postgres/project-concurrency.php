<?php

// Standalone PostgreSQL test. Only the randomly created, private test schema is migrated.
use App\Models\Badge;
use App\Models\Challenge;
use App\Models\ChallengeParticipant;
use App\Models\PointTransaction;
use App\Models\PointWallet;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\StepRecord;
use App\Models\User;
use App\Models\UserBadge;
use App\Services\ChallengeService;
use App\Services\ProjectQr;
use App\Services\RewardService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function verify(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

verify($app->environment('local', 'testing') && DB::getDriverName() === 'pgsql', 'Use local or test PostgreSQL.');
config(['cache.default' => 'array', 'queue.default' => 'sync', 'wellpoint.vapid.privateKey' => null]);
$worker = isset($argv[1]);
$schema = $worker ? $argv[1] : 'wp_test_'.bin2hex(random_bytes(10));
verify((bool) preg_match('/^wp_test_[a-f0-9]{20}$/D', $schema), 'Unexpected schema.');

if (! $worker) {
    DB::statement("CREATE SCHEMA $schema");
}

try {
    DB::statement("SET search_path TO $schema");
    config(['database.connections.pgsql.search_path' => $schema]);
    verify(DB::scalar('SELECT current_schema()') === $schema, 'Incorrect search path.');
    if ($worker) {
        [,,$operation,$memberId,$itemId,$barrier] = $argv;
        $user = User::findOrFail($memberId);
        echo "ready\n";
        fflush(STDOUT);
        DB::select('SELECT pg_advisory_lock_shared(?)', [(int) $barrier]);
        try {
            match ($operation) {
                'join' => app(ChallengeService::class)->join($user, (int) $itemId, null),
                'redeem' => app(RewardService::class)->redeem($user, (int) $itemId, (string) Str::uuid(), 5),
                'collect' => app(RewardService::class)->collect($user, $itemId),
                default => throw new RuntimeException('Unknown operation'),
            };
            echo "success\n";
        } catch (ValidationException $exception) {
            echo "declined\n";
        }

        return;
    }

    verify(Artisan::call('migrate', ['--force' => true]) === 0, Artisan::output());
    (new RolePermissionSeeder)->run();

    $race = function (string $operation, array $users, int|string $item) use ($schema): int {
        $barrier = random_int(1, 2147483647);
        DB::select('SELECT pg_advisory_lock(?)', [$barrier]);
        $workers = [];
        try {
            foreach ($users as $user) {
                $process = new Process([PHP_BINARY, __FILE__, $schema, $operation, $user->id, $item, $barrier]);
                $process->setTimeout(30);
                $process->start();
                $workers[] = $process;
            }
            foreach ($workers as $process) {
                $process->waitUntil(fn ($type, $output) => str_contains($output, 'ready'));
                verify($process->isRunning(), $process->getErrorOutput().$process->getOutput());
            }
        } finally {
            DB::select('SELECT pg_advisory_unlock(?)', [$barrier]);
        }
        $success = 0;
        foreach ($workers as $process) {
            $process->wait();
            verify($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
            $success += (int) str_contains($process->getOutput(), 'success');
        }

        return $success;
    };

    $first = User::factory()->create()->assignRole('staff');
    $second = User::factory()->create()->assignRole('staff');
    $admin = User::factory()->create()->assignRole('admin');
    $challenge = Challenge::create(['slug' => 'daily', 'name' => 'Walk', 'period_type' => 'daily', 'scope_type' => 'individual',
        'metric' => 'verified_steps', 'target_value' => 5000, 'bonus_points' => 5, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(), 'status' => 'published']);
    Badge::create(['key' => 'first', 'name' => 'First', 'rule_configuration' => ['metric' => 'completed_challenges', 'target' => 1]]);
    StepRecord::factory()->for($first)->create();
    verify($race('join', [$first, $first], $challenge->id) === 2, 'Enrollment was not idempotent');
    verify(ChallengeParticipant::count() === 1 && UserBadge::count() === 1 && PointTransaction::count() === 1 && PointWallet::sole()->available_points === 5, 'Duplicate content or bonus');
    echo "PASS concurrent enrollment, achievement and bonus\n";
    PointWallet::factory()->for($second)->create(['available_points' => 5, 'lifetime_earned_points' => 5]);
    $reward = Reward::create(['sku' => 'last', 'name' => 'Last item', 'points_cost' => 5, 'stock_quantity' => 1]);
    verify($race('redeem', [$first, $second], $reward->id) === 1, 'Incorrect number of redemptions');
    verify($reward->refresh()->stock_quantity === 0 && PointTransaction::count() === 2 && (int) PointWallet::sum('available_points') === 5, 'Incorrect stock or ledger');
    echo "PASS concurrent last item\n";
    $entry = RewardRedemption::sole();
    verify($race('collect', [$admin, $admin], ProjectQr::pickup($entry)) === 1 && $entry->refresh()->status === 'collected', 'Double pickup');
    echo "PASS single-use pickup\n";
    $remaining = $first->id === $entry->user_id ? $second : $first;
    $other = Reward::create(['sku' => 'more', 'name' => 'More items', 'points_cost' => 5, 'stock_quantity' => 2]);
    verify($race('redeem', [$remaining, $remaining], $other->id) === 1, 'Double spend');
    verify($other->refresh()->stock_quantity === 1 && PointTransaction::count() === 3 && (int) PointWallet::sum('available_points') === 0, 'Incorrect balance');
    echo "PASS concurrent wallet spending\n";
} finally {
    if (! $worker) {
        DB::statement("DROP SCHEMA $schema CASCADE");
    }
}
