<?php

namespace App\Services;

use App\Models\ActivitySubmission;
use App\Models\AuditLog;
use App\Models\StepEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Throwable;

final class EvidenceLifecycle
{
    private const FILES = [
        'step_evidences' => ['file_path', 'step-evidences', StepEvidence::class],
        'activity_submissions' => ['evidence_path', 'activities', ActivitySubmission::class],
    ];

    /** @return array<string, int> */
    public function prune(int $days, bool $apply): array
    {
        if ($days < 1 || $days > 36500) {
            throw new LogicException('Invalid retention period');
        }
        $cutoff = now()->subDays($days);
        $counts = [];
        foreach (self::FILES as $table => [$column,$prefix,$model]) {
            $query = DB::table($table)
                ->whereIn('status', ['approved', 'rejected'])
                ->whereNull('evidence_removed_at')
                ->where('reviewed_at', '<', $cutoff)
                ->whereNotNull($column)->where($column, '<>', '');
            $counts[$table] = $query->count();
            if (! $apply) {
                continue;
            }

            // Recheck eligibility under lock. Never touch a file until the reference is detached.
            $query->select('id')->chunkById(100, function ($rows) use ($query, $column, $prefix, $table, $model): void {
                foreach ($rows as $candidate) {
                    DB::transaction(function () use ($query, $candidate, $column, $prefix, $table, $model): void {
                        $row = (clone $query)->select(['id', 'user_id', $column])->where('id', $candidate->id)->lockForUpdate()->first();
                        if (! $row) {
                            return;
                        }
                        $this->enqueue($row->{$column}, $prefix, $row->user_id);
                        $changes = $table === 'step_evidences'
                            ? ['file_path' => '', 'original_name' => null, 'ocr_payload' => null, 'perceptual_hash' => null, 'ocr_steps' => null, 'ocr_date' => null, 'ocr_confidence' => null, 'image_width' => null, 'image_height' => null, 'file_size' => null, 'mime_type' => null]
                            : ['evidence_path' => null, 'evidence_sha256' => null];
                        DB::table($table)->where('id', $row->id)->update([...$changes, 'evidence_removed_at' => now(), 'updated_at' => now()]);
                        AuditLog::query()->create(['auditable_type' => $model, 'auditable_id' => $row->id, 'event' => 'evidence.detached']);
                    }, 3);
                }
            });
        }

        return $counts;
    }

    /** A ledger entry cannot be cascaded away. Track its review separately. */
    public function deleteOrRequestReview(User $actor): ?int
    {
        return DB::transaction(function () use ($actor): ?int {
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            if ($user->pointTransactions()->exists() || DB::table('reward_redemptions')->where('user_id', $user->id)->exists()) {
                $requests = DB::table('account_deletion_requests');
                $pending = (clone $requests)->where('user_id', $user->id)->whereNull('resolved_at')->value('id');
                if ($pending) {
                    return (int) $pending;
                }

                return $requests->insertGetId(['user_id' => $user->id]);
            }

            foreach (self::FILES as $table => [$column,$prefix]) {
                $paths = DB::table($table)->where('user_id', $user->id)->whereNotNull($column)->where($column, '<>', '')->pluck($column);
                foreach ($paths as $path) {
                    $this->enqueue($path, $prefix, $user->id);
                }
            }
            $user->notifications()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $user->delete();

            return null;
        }, 3);
    }

    private function enqueue(string $path, string $prefix, int $userId): void
    {
        if (! str_starts_with($path, "{$prefix}/{$userId}/") || ! self::validPath($path)) {
            throw new LogicException('Unexpected evidence location. Review storage before deletion.');
        }
        DB::table('evidence_file_deletions')->insertOrIgnore(['path' => $path]);
    }

    private static function validPath(string $path): bool
    {
        return preg_match('~\A(?:step-evidences/[0-9]+/[0-9]{4}-[0-9]{2}|activities/[0-9]+)/[a-zA-Z0-9_-]+\.(?:jpe?g|png|webp)\z~D', $path) === 1;
    }

    /** Returns the number of failures. Retain failed rows for the next scheduled attempt. */
    public function drain(): int
    {
        $failures = 0;
        foreach (DB::table('evidence_file_deletions')->lazyById(100) as $job) {
            try {
                if (! self::validPath($job->path) || ! Storage::disk('local')->delete($job->path)) {
                    throw new LogicException('Deletion failed');
                }
                DB::table('evidence_file_deletions')->where('id', $job->id)->delete();
            } catch (Throwable) {
                Log::error('evidence.delete_failed', ['job_id' => $job->id]);
                $failures++;
            }
        }

        return $failures;
    }
}
