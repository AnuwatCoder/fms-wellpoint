<?php

namespace App\Http\Controllers;

use App\Models\ActivityCategory;
use App\Models\ActivitySubmission;
use App\Models\Badge;
use App\Models\Challenge;
use App\Models\ChallengeParticipant;
use App\Models\HealthActivity;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Services\ActivityService;
use App\Services\ChallengeService;
use App\Services\ProjectAudit;
use App\Services\RewardService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProjectAdminController extends Controller
{
    public const SECTIONS = [
        'categories' => ['หมวดหมู่', 'activities.manage', ActivityCategory::class],
        'activities' => ['กิจกรรม', 'activities.manage', HealthActivity::class],
        'challenges' => ['ภารกิจ', 'challenges.manage', Challenge::class],
        'badges' => ['เหรียญ', 'badges.manage', Badge::class],
        'rewards' => ['รางวัล', 'rewards.manage', Reward::class],
    ];

    private function resource(string $section): Model
    {
        abort_unless(isset(self::SECTIONS[$section]), 404);
        [, $ability, $class] = self::SECTIONS[$section];
        Gate::authorize($ability);

        return new $class;
    }

    public function index(Request $request, string $section): View
    {
        $model = $this->resource($section);
        $edit = $request->integer('edit');

        return view('project.admin', [
            'section' => $section, 'sections' => self::SECTIONS, 'item' => $edit ? $model->newQuery()->findOrFail($edit) : $model,
            'items' => $model->newQuery()->latest('id')->paginate(12),
            'categories' => $section === 'activities' ? ActivityCategory::query()->orderBy('name')->get() : [],
            'pending' => $section === 'activities' ? ActivitySubmission::query()->with(['user', 'activity'])->where('status', 'pending')->oldest('id')->paginate(12, ['*'], 'reviews') : null,
            'pickups' => $section === 'rewards' ? RewardRedemption::query()->with(['reward', 'user'])->latest('id')->paginate(12, ['*'], 'pickups') : null,
        ]);
    }

    public function save(Request $request, string $section, ?int $id = null): RedirectResponse
    {
        $model = $this->resource($section);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $common = $request->validate(['name' => 'required|string|max:120', 'description' => 'nullable|string|max:1000']);
        DB::transaction(function () use ($model, $id, $section, $actor, $common, $request): void {
            $item = $id ? $model->newQuery()->lockForUpdate()->findOrFail($id) : $model;
            $attributes = match (true) {
                $item instanceof HealthActivity => $this->activity($request),
                $item instanceof Challenge => $this->challenge($request, $item),
                $item instanceof Badge => $this->badge($request),
                $item instanceof Reward => $this->reward($request, $item),
                default => ['is_active' => $request->boolean('is_active')],
            };
            if (! $id) {
                $identifier = match ($section) {
                    'badges' => 'key',
                    'rewards' => 'sku',
                    default => 'slug',
                };
                $item->setAttribute($identifier, (string) Str::uuid());
            }
            $item->fill([...$common, ...$attributes]);
            $changed = array_keys($item->getDirty());
            $item->save();
            ProjectAudit::record($actor, $item, $section.($id ? '.updated' : '.created'), ['fields' => $changed]);
        }, 3);

        return to_route('project.admin', $section)->with('success', 'บันทึกเรียบร้อยแล้ว');
    }

    /** @return array<string,mixed> */
    private function activity(Request $request): array
    {
        $data = $request->validate([
            'activity_category_id' => 'required|integer|exists:activity_categories,id',
            'evidence_type' => ['required', Rule::in(array_keys(ActivityService::MODES))],
            'approval_mode' => ['required', Rule::in(array_keys(ActivityService::APPROVALS))],
            'frequency' => ['required', Rule::in(array_keys(ActivityService::FREQUENCIES))],
            'status' => 'required|in:draft,published,archived', 'points' => 'required|integer|min:0|max:1000000',
            'maximum_points' => 'nullable|integer|min:1|max:10000000',
            'minimum_steps' => 'nullable|required_if:evidence_type,step_count|integer|min:1|max:200000',
        ]);
        if (in_array($data['evidence_type'], ['photo', 'admin_confirmation'], true) || $data['frequency'] === 'unlimited') {
            $data['approval_mode'] = 'manual';
        }
        $data['configuration'] = ['minimum_steps' => (int) ($data['minimum_steps'] ?? 1)];
        unset($data['minimum_steps']);

        return [...$data, ...$this->dates($request)];
    }

    /** @return array<string,mixed> */
    private function challenge(Request $request, Challenge $challenge): array
    {
        $data = $request->validate([
            'status' => 'required|in:draft,published,cancelled,completed',
            'period_type' => 'required|in:daily,weekly,monthly,custom',
            'scope_type' => ['required', Rule::in(array_keys(ChallengeService::SCOPES))],
            'metric' => ['required', Rule::in(array_keys(ChallengeService::METRICS))],
            'target_value' => 'required|integer|min:1|max:1000000000',
            'bonus_points' => 'required|integer|min:0|max:1000000',
            'starts_at' => 'required|date_format:Y-m-d',
            'ends_at' => 'required_if:period_type,custom|nullable|date_format:Y-m-d',
        ]);
        $start = CarbonImmutable::parse($data['starts_at'], config('wellpoint.display_timezone'))->startOfDay();
        $end = match ($data['period_type']) {
            'daily' => $start,
            'weekly' => $start->addDays(6),
            'monthly' => $start->addMonthNoOverflow()->subDay(),
            default => CarbonImmutable::parse($data['ends_at'], config('wellpoint.display_timezone')),
        };
        if ($end->lt($start)) {
            throw ValidationException::withMessages(['ends_at' => 'วันสิ้นสุดต้องไม่อยู่ก่อนวันเริ่มต้น']);
        }
        $data['starts_at'] = $start->utc();
        $data['ends_at'] = $end->endOfDay()->utc();
        if ($challenge->exists && ChallengeParticipant::query()->where('challenge_id', $challenge->id)->exists()) {
            $challenge->fill($data);
            if ($challenge->isDirty(['period_type', 'scope_type', 'metric', 'target_value', 'bonus_points', 'starts_at', 'ends_at'])) {
                throw ValidationException::withMessages(['challenge' => 'แก้กติกาไม่ได้เมื่อมีผู้เข้าร่วมแล้ว']);
            }
        }

        return $data;
    }

    /** @return array<string,mixed> */
    private function badge(Request $request): array
    {
        $rule = $request->validate([
            'metric' => ['required', Rule::in([...array_keys(ChallengeService::METRICS), 'completed_challenges'])],
            'target' => 'required|integer|min:1|max:1000000000',
        ]);

        return ['is_active' => $request->boolean('is_active'), 'rule_configuration' => $rule];
    }

    /** @return array<string,mixed> */
    private function reward(Request $request, Reward $reward): array
    {
        $data = $request->validate(['points_cost' => 'required|integer|min:1|max:1000000', 'stock_quantity' => 'required|integer|min:0|max:1000000']);
        if ($reward->exists && $request->integer('previous_stock', -1) !== $reward->stock_quantity) {
            throw ValidationException::withMessages(['stock_quantity' => 'จำนวนคงเหลือเปลี่ยนไป กรุณาโหลดข้อมูลล่าสุดก่อนแก้ไข']);
        }

        return [...$data, 'is_active' => $request->boolean('is_active'), ...$this->dates($request, 'available_from', 'available_until')];
    }

    /** @return array<string, CarbonImmutable|null> */
    private function dates(Request $request, string $start = 'starts_at', string $end = 'ends_at'): array
    {
        $request->validate([$start => 'nullable|date_format:Y-m-d', $end => 'nullable|date_format:Y-m-d'.($request->filled($start) ? '|after_or_equal:'.$start : '')]);
        $zone = config('wellpoint.display_timezone');

        return [
            $start => $request->date($start, 'Y-m-d', $zone)?->toImmutable()->startOfDay()->utc(),
            $end => $request->date($end, 'Y-m-d', $zone)?->toImmutable()->endOfDay()->utc(),
        ];
    }

    public function review(Request $request, int $submission, ActivityService $service): RedirectResponse
    {
        $request->validate(['decision' => 'required|in:approved,rejected', 'note' => 'nullable|required_if:decision,rejected|string|max:500']);
        $service->review($request->user(), $submission, $request->input('decision') === 'approved', $request->input('note'));

        return back()->with('success', 'บันทึกผลตรวจแล้ว');
    }

    public function collect(Request $request, RewardService $service): RedirectResponse
    {
        $request->validate(['code' => 'required|string|size:32']);
        $service->collect($request->user(), $request->input('code'));

        return back()->with('success', 'บันทึกการส่งมอบรางวัลแล้ว');
    }
}
