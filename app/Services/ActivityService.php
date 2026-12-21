<?php

namespace App\Services;

use App\Enums\PointTransactionType;
use App\Models\ActivityCategory;
use App\Models\ActivitySubmission;
use App\Models\HealthActivity;
use App\Models\StepRecord;
use App\Models\User;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Throwable;

final class ActivityService
{
    public const MODES = ['photo' => 'อัปโหลดภาพ', 'qr_code' => 'สแกน QR', 'step_count' => 'ก้าวที่ยืนยันวันนี้', 'manual_check_in' => 'เช็กอินด้วยตัวเอง', 'admin_confirmation' => 'ผู้ดูแลยืนยัน'];

    public const FREQUENCIES = ['once' => 'ครั้งเดียว', 'daily' => 'วันละครั้ง', 'weekly' => 'สัปดาห์ละครั้ง', 'monthly' => 'เดือนละครั้ง', 'unlimited' => 'ไม่จำกัด'];

    public const APPROVALS = ['manual' => 'ตรวจทุกครั้ง', 'automatic' => 'อัตโนมัติ', 'risk_based' => 'ตรวจเมื่อมีความเสี่ยง'];

    public function __construct(private PointLedger $ledger, private ProjectNotice $notice, private ChallengeService $challenges) {}

    /** @return Builder<HealthActivity> */
    public static function openActivities(): Builder
    {
        return HealthActivity::query()->whereHas('category', fn ($q) => $q->where('is_active', true))
            ->where('status', 'published')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()));
    }

    public static function periodStart(string $frequency, CarbonImmutable $today): ?CarbonImmutable
    {
        return match ($frequency) {
            'daily' => $today,
            'weekly' => $today->startOfWeek(CarbonImmutable::MONDAY),
            'monthly' => $today->startOfMonth(),
            default => null,
        };
    }

    public function submit(User $member, int $id, string $requestId, ?UploadedFile $photo = null, ?string $code = null): ActivitySubmission
    {
        Gate::forUser($member)->authorize('activities.submit');
        $path = null;
        try {
            return DB::transaction(function () use ($member, $id, $requestId, $photo, $code, &$path): ActivitySubmission {
                User::query()->lockForUpdate()->findOrFail($member->id);
                $key = Uuid::uuid5(Uuid::NAMESPACE_URL, "submit:{$member->id}:{$requestId}")->toString();
                $existing = ActivitySubmission::query()->where('idempotency_key', $key)->first();
                if ($existing) {
                    abort_if($existing->health_activity_id !== $id, 409);

                    return $existing;
                }
                $activity = HealthActivity::query()->lockForUpdate()->findOrFail($id);
                $category = ActivityCategory::query()->sharedLock()->findOrFail($activity->activity_category_id);
                if (! $category->is_active || $activity->status !== 'published' || $activity->starts_at?->isFuture() || $activity->ends_at?->isPast()) {
                    throw ValidationException::withMessages(['activity' => 'กิจกรรมไม่ได้เปิดรับหลักฐานในขณะนี้']);
                }

                $today = CarbonImmutable::now(config('wellpoint.display_timezone'))->startOfDay();
                $previous = ActivitySubmission::query()->where('health_activity_id', $id)->where('user_id', $member->id)->whereIn('status', ['pending', 'approved']);
                $since = self::periodStart($activity->frequency, $today);
                $period = clone $previous;
                if ($since) {
                    $period->where('submitted_at', '>=', $since->utc());
                }
                if ($activity->frequency !== 'unlimited' && $period->exists()) {
                    throw ValidationException::withMessages(['activity' => 'คุณส่งกิจกรรมนี้ในรอบนี้แล้ว']);
                }

                $points = $activity->points;
                if ($activity->maximum_points !== null) {
                    $reserved = $previous->get(['submission_data'])->sum(fn (ActivitySubmission $row): int => (int) ($row->submission_data['points'] ?? 0));
                    $points = min($points, $activity->maximum_points - $reserved);
                    if ($points <= 0) {
                        throw ValidationException::withMessages(['activity' => 'ได้รับคะแนนครบตามเพดานกิจกรรมแล้ว']);
                    }
                }
                $data = ['points' => $points, 'mode' => $activity->evidence_type];
                $hash = null;
                $review = $activity->approval_mode === 'manual';
                $risk = 'low';
                switch ($activity->evidence_type) {
                    case 'photo':
                        if (! $photo) {
                            throw ValidationException::withMessages(['photo' => 'กรุณาแนบภาพกิจกรรม']);
                        }
                        $hash = hash_file('sha256', $photo->getPathname());
                        if (! $hash) {
                            throw new RuntimeException('Could not hash evidence.');
                        }
                        if (ActivitySubmission::query()->where('evidence_sha256', $hash)->where('status', '!=', 'rejected')->exists()) {
                            $risk = 'high';
                        }
                        $review = true;
                        $path = $photo->store("activities/{$member->id}", 'local');
                        if (! $path) {
                            throw new RuntimeException('Private upload failed.');
                        }
                        break;
                    case 'qr_code':
                        if (! hash_equals(ProjectQr::activity($activity), strtoupper((string) $code))) {
                            throw ValidationException::withMessages(['code' => 'QR ไม่ตรงกับกิจกรรมนี้']);
                        }
                        break;
                    case 'step_count':
                        $steps = (int) StepRecord::query()->where('user_id', $member->id)->whereDate('activity_date', $today->toDateString())->value('verified_steps');
                        $required = max(1, (int) ($activity->configuration['minimum_steps'] ?? 1));
                        if ($steps < $required) {
                            throw ValidationException::withMessages(['steps' => "ต้องมีก้าวที่ยืนยันแล้วอย่างน้อย {$required} ก้าววันนี้"]);
                        }
                        $data['steps'] = $steps;
                        break;
                    case 'admin_confirmation':
                        $review = true;
                        break;
                    case 'manual_check_in':
                        if ($activity->approval_mode === 'risk_based') {
                            $risk = 'medium';
                            $review = true;
                        }
                        break;
                    default: abort(422);
                }
                if ($activity->frequency === 'unlimited') {
                    $review = true;
                }
                $row = ActivitySubmission::query()->create([
                    'user_id' => $member->id, 'health_activity_id' => $id, 'submitted_at' => now(), 'idempotency_key' => $key,
                    'risk_level' => $risk, 'status' => 'pending', 'submission_data' => $data, 'evidence_sha256' => $hash, 'evidence_path' => $path,
                ]);
                if (! $review) {
                    $this->decide($row, true, null, null);
                }

                return $row;
            });
        } catch (Throwable $exception) {
            if ($path && ! ActivitySubmission::query()->where('evidence_path', $path)->exists()) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
    }

    public function recordParticipation(User $actor, int $memberId, int $activityId, string $requestId, ?string $note): ActivitySubmission
    {
        Gate::forUser($actor)->authorize('activities.manage');
        $key = Uuid::uuid5(Uuid::NAMESPACE_URL, "admin-participation:{$actor->id}:{$requestId}")->toString();

        return DB::transaction(function () use ($actor, $memberId, $activityId, $key, $note): ActivitySubmission {
            $member = User::query()->whereKeyNot($actor->id)->lockForUpdate()->findOrFail($memberId);
            $existing = ActivitySubmission::query()->where('idempotency_key', $key)->first();
            if ($existing) {
                abort_if($existing->user_id !== $member->id || $existing->health_activity_id !== $activityId, 409);

                return $existing;
            }
            abort_if($member->status !== 'active' || $member->approved_at === null
                || $member->roles()->where('name', '!=', UserRole::Staff->value)->exists(), 404);

            $activity = HealthActivity::query()->lockForUpdate()->findOrFail($activityId);
            $category = ActivityCategory::query()->sharedLock()->findOrFail($activity->activity_category_id);
            if (! $category->is_active || $activity->status !== 'published' || $activity->starts_at?->isFuture() || $activity->ends_at?->isPast()) {
                throw ValidationException::withMessages(['activity' => 'กิจกรรมไม่ได้เปิดให้บันทึกการเข้าร่วมในขณะนี้']);
            }

            $today = CarbonImmutable::now(config('wellpoint.display_timezone'))->startOfDay();
            $previous = ActivitySubmission::query()->where('health_activity_id', $activity->id)
                ->where('user_id', $member->id)->whereIn('status', ['pending', 'approved']);
            $period = clone $previous;
            $since = self::periodStart($activity->frequency, $today);
            if ($since) {
                $period->where('submitted_at', '>=', $since->utc());
            }
            if ($activity->frequency !== 'unlimited' && $period->exists()) {
                throw ValidationException::withMessages(['activity' => 'ผู้เข้าร่วมมีกิจกรรมนี้ในรอบปัจจุบันแล้ว']);
            }

            $points = $activity->points;
            if ($activity->maximum_points !== null) {
                $reserved = $previous->get(['submission_data'])
                    ->sum(fn (ActivitySubmission $row): int => (int) ($row->submission_data['points'] ?? 0));
                $points = min($points, $activity->maximum_points - $reserved);
                if ($points <= 0) {
                    throw ValidationException::withMessages(['activity' => 'ผู้เข้าร่วมได้รับคะแนนครบตามเพดานกิจกรรมแล้ว']);
                }
            }

            $submission = ActivitySubmission::query()->create([
                'user_id' => $member->id,
                'health_activity_id' => $activity->id,
                'submitted_at' => now(),
                'idempotency_key' => $key,
                'risk_level' => 'low',
                'status' => 'pending',
                'submission_data' => [
                    'points' => $points,
                    'mode' => 'admin_confirmation',
                    'recorded_by' => $actor->id,
                ],
            ]);
            $this->decide($submission, true, $actor, $note);

            return $submission;
        }, 3);
    }

    public function review(User $actor, int $id, bool $approve, ?string $note): void
    {
        Gate::forUser($actor)->authorize('activities.manage');
        DB::transaction(function () use ($actor, $id, $approve, $note): void {
            $row = ActivitySubmission::query()->lockForUpdate()->findOrFail($id);
            abort_if($row->user_id === $actor->id, 403);
            if ($row->status !== 'pending') {
                if ($row->status === ($approve ? 'approved' : 'rejected')) {
                    return;
                }
                throw ValidationException::withMessages(['review' => 'มีการตัดสินรายการนี้แล้ว']);
            }
            User::query()->lockForUpdate()->findOrFail($row->user_id);
            $this->decide($row, $approve, $actor, $note);
        }, 3);
    }

    private function decide(ActivitySubmission $row, bool $approve, ?User $actor, ?string $note): void
    {
        $row->update(['status' => $approve ? 'approved' : 'rejected', 'reviewed_at' => now(), 'reviewed_by' => $actor?->id, 'review_note' => $note]);
        if ($actor) {
            ProjectAudit::record($actor, $row, 'activity.'.$row->status);
        }
        $points = (int) $row->submission_data['points'];
        if ($approve) {
            if ($points > 0) {
                $this->ledger->post($row->user_id, $row, PointTransactionType::Earn, $points, $row->submitted_at->setTimezone(config('wellpoint.display_timezone'))->toDateString());
            }
            $this->challenges->refresh($row->user_id);
        }
        $name = $row->activity()->firstOrFail()->name;
        $this->notice->send($row->user_id, 'activities', $approve ? "ผ่านกิจกรรม {$name} ได้รับ {$points} WellPoint" : "กิจกรรม {$name} ไม่ผ่านการตรวจสอบ กรุณาดูเหตุผลในประวัติ");
    }
}
