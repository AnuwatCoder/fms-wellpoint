<?php

namespace App\Http\Controllers;

use App\Models\ActivityCategory;
use App\Models\ActivitySubmission;
use App\Models\Badge;
use App\Models\Challenge;
use App\Models\HealthActivity;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Services\ActivityService;
use App\Services\ChallengeService;
use App\Services\ProjectAudit;
use App\Services\RewardService;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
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

    private const CATALOGUE_FILTERS = ['q', 'filter', 'category', 'page'];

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

        if ($model instanceof Reward) {
            if ($edit || $request->boolean('create')) {
                return view('project.reward-editor', [
                    'item' => $edit ? Reward::query()->findOrFail($edit) : $model,
                    'filters' => $request->only('q', 'status', 'page'),
                ]);
            }

            return $this->rewards($request);
        }

        if ($model instanceof HealthActivity && $request->boolean('participation')) {
            return $this->participationForm($request);
        }

        $statuses = match ($section) {
            'activities' => ['draft' => 'ฉบับร่าง', 'published' => 'เผยแพร่', 'archived' => 'เก็บเข้าคลัง'],
            'challenges' => ['draft' => 'ฉบับร่าง', 'published' => 'เผยแพร่', 'completed' => 'สิ้นสุด', 'cancelled' => 'ยกเลิก'],
            default => ['active' => 'เปิดใช้งาน', 'inactive' => 'ปิดใช้งาน'],
        };
        $data = [
            'section' => $section, 'label' => self::SECTIONS[$section][0], 'statuses' => $statuses,
            'categories' => $model instanceof HealthActivity ? ActivityCategory::query()->orderBy('name')->get(['id', 'name', 'is_active']) : [],
        ];

        if ($edit || $request->boolean('create')) {
            $item = $edit ? $model->newQuery()->findOrFail($edit) : $model;

            return view('project.admin-editor', [
                ...$data, 'item' => $item, 'filters' => $request->only(self::CATALOGUE_FILTERS),
                'rulesLocked' => $item instanceof Challenge && $item->exists && $item->participants()->exists(),
            ]);
        }

        $reviews = $model instanceof HealthActivity && ($request->query('tab') === 'reviews' || $request->has('reviews'));
        $search = $this->searchTerm($request);
        $options = $reviews ? ['high' => 'ความเสี่ยงสูง', 'medium' => 'ความเสี่ยงกลาง', 'low' => 'ความเสี่ยงต่ำ'] : $statuses;
        $filter = $request->query('filter');
        $filter = is_string($filter) && isset($options[$filter]) ? $filter : '';
        $category = $request->integer('category');
        $activeKey = isset($statuses['published']) ? 'published' : 'active';
        $total = $model->newQuery()->count();
        $active = $activeKey === 'active'
            ? $model->newQuery()->where('is_active', true)->count()
            : $model->newQuery()->where('status', 'published')->count();
        $other = match ($section) {
            'activities' => ActivitySubmission::query()->where('status', 'pending')->count(),
            'challenges' => Challenge::query()->where('status', 'draft')->count(),
            default => $total - $active,
        };

        $query = $reviews
            ? $this->reviewQueue($search, $filter)
            : $this->catalogue($model, $search, $filter, $category);

        return view('project.admin', [
            ...$data, 'reviews' => $reviews, 'search' => $search, 'options' => $options, 'filter' => $filter,
            'category' => $category, 'total' => $total, 'activeKey' => $activeKey, 'active' => $active, 'other' => $other,
            'items' => $query->paginate(pageName: $reviews ? 'reviews' : 'page')->withQueryString(),
            'filters' => $request->only(self::CATALOGUE_FILTERS),
        ]);
    }

    /** @return Builder<User> */
    private function eligibleParticipants(User $actor): Builder
    {
        return User::query()->where('status', 'active')->whereNotNull('approved_at')->whereKeyNot($actor->id)
            ->whereDoesntHave('roles', fn (Builder $roles) => $roles->where('name', '!=', UserRole::Staff->value));
    }

    private function participationForm(Request $request): View
    {
        $request->validate(['q' => 'nullable|string|max:120', 'member' => 'nullable|integer|min:1']);
        $actor = $this->member($request);
        $search = $request->string('q')->trim()->toString();
        $participants = $this->eligibleParticipants($actor);
        $selected = $request->integer('member')
            ? (clone $participants)->with('department:id,name')->findOrFail($request->integer('member'))
            : null;

        return view('project.activity-participation', [
            'search' => $search,
            'selected' => $selected,
            'members' => (clone $participants)->with('department:id,name')
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->whereLike('name', "%{$search}%")
                    ->orWhereLike('email', "%{$search}%")
                    ->orWhereLike('employee_no', "%{$search}%")))
                ->orderBy('name')->orderBy('id')->paginate()->withQueryString(),
            'activities' => ActivityService::openActivities()->with('category:id,name')->orderBy('name')->orderBy('id')
                ->get(['id', 'activity_category_id', 'name', 'points', 'frequency']),
        ]);
    }

    /** @return Builder<ActivitySubmission> */
    private function reviewQueue(string $search, string $risk): Builder
    {
        $query = ActivitySubmission::query()->where('status', 'pending')
            ->with(['user:id,name', 'activity:id,name'])->oldest('id');

        if ($risk !== '') {
            $query->where('risk_level', $risk);
        }
        if ($search !== '') {
            $query->where(fn ($query) => $query
                ->whereHas('activity', fn ($activity) => $activity->whereLike('name', "%{$search}%"))
                ->orWhereHas('user', fn ($user) => $user->whereLike('name', "%{$search}%")));
        }

        return $query;
    }

    /** @return Builder<Model> */
    private function catalogue(Model $model, string $search, string $filter, int $category): Builder
    {
        $query = $model->newQuery()->latest('id');
        match (true) {
            $model instanceof HealthActivity => $query->with('category:id,name,is_active')
                ->when($category, fn ($query) => $query->where('activity_category_id', $category)),
            $model instanceof ActivityCategory => $query->withCount('activities'),
            $model instanceof Challenge => $query->withCount('participants'),
            $model instanceof Badge => $query->withCount('awards'),
            default => abort(404),
        };

        if ($filter !== '') {
            if ($model instanceof ActivityCategory || $model instanceof Badge) {
                $query->where('is_active', $filter === 'active');
            } else {
                $query->where('status', $filter);
            }
        }
        if ($search !== '') {
            $query->whereLike('name', "%{$search}%");
        }

        return $query;
    }

    private function searchTerm(Request $request): string
    {
        return is_string($request->query('q')) ? $request->string('q')->trim()->substr(0, 120)->toString() : '';
    }

    private function rewards(Request $request): View
    {
        $pickups = $request->query('tab') === 'pickups' || $request->has('pickups');
        $search = $this->searchTerm($request);
        $statuses = $pickups
            ? ['approved' => 'รอรับของ', 'collected' => 'รับแล้ว', 'pending' => 'รออนุมัติ', 'cancelled' => 'ยกเลิก', 'expired' => 'หมดอายุ']
            : ['available' => 'พร้อมแลก', 'empty' => 'ของหมด', 'inactive' => 'ปิดใช้งาน'];
        $status = $request->query('status');
        $status = is_string($status) && isset($statuses[$status]) ? $status : '';
        $now = now();
        $waiting = RewardRedemption::query()->where('status', 'approved')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', $now));

        if ($pickups) {
            $items = match ($status) {
                'approved' => clone $waiting,
                'expired' => RewardRedemption::query()->where(fn ($query) => $query->where('status', 'expired')
                    ->orWhere(fn ($query) => $query->where('status', 'approved')->where('expires_at', '<', $now))),
                '' => RewardRedemption::query(),
                default => RewardRedemption::query()->where('status', $status),
            };
            $items->with(['reward:id,name', 'user:id,name']);
            if ($search !== '') {
                $items->where(function ($query) use ($search): void {
                    $query->whereHas('reward', fn ($reward) => $reward->whereLike('name', "%{$search}%"))
                        ->orWhereHas('user', fn ($user) => $user->whereLike('name', "%{$search}%"));

                    if (preg_match('/^#?([a-f0-9]{1,8})$/i', $search, $matches)) {
                        $query->orWhereLike('redemption_code', $matches[1].'%');
                    }
                });
            }
        } else {
            $items = Reward::query();
            if ($search !== '') {
                $items->whereLike('name', "%{$search}%");
            }
            match ($status) {
                'available' => $items->where('is_active', true)->where('stock_quantity', '>', 0)
                    ->where(fn ($query) => $query->whereNull('available_from')->orWhere('available_from', '<=', $now))
                    ->where(fn ($query) => $query->whereNull('available_until')->orWhere('available_until', '>=', $now)),
                'empty' => $items->where('stock_quantity', 0),
                'inactive' => $items->where('is_active', false),
                default => null,
            };
        }

        return view('project.admin-rewards', [
            'pickups' => $pickups, 'search' => $search, 'statuses' => $statuses, 'status' => $status,
            'total' => Reward::query()->count(),
            'empty' => Reward::query()->where('stock_quantity', 0)->count(),
            'waiting' => $waiting->count(),
            'items' => $items->latest('id')->paginate(pageName: $pickups ? 'pickups' : 'page')->withQueryString(),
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

        $filters = $id ? $request->only($model instanceof Reward ? ['q', 'status', 'page'] : self::CATALOGUE_FILTERS) : [];

        return to_route('project.admin', ['section' => $section, ...$filters])->with('success', 'บันทึกเรียบร้อยแล้ว');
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
        $locked = $challenge->exists && $challenge->participants()->exists();
        if ($locked && ! $request->hasAny(['period_type', 'scope_type', 'metric', 'target_value', 'bonus_points', 'starts_at', 'ends_at'])) {
            return $request->validate(['status' => 'required|in:draft,published,cancelled,completed']);
        }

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
        if ($locked) {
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

    public function participate(Request $request, ActivityService $service): RedirectResponse
    {
        $data = $request->validate([
            'request_id' => 'required|uuid',
            'member_id' => 'required|integer|min:1',
            'health_activity_id' => 'required|integer|min:1',
            'note' => 'nullable|string|max:500',
        ]);
        $actor = $this->member($request);
        $service->recordParticipation(
            $actor,
            (int) $data['member_id'],
            (int) $data['health_activity_id'],
            $data['request_id'],
            $data['note'] ?? null,
        );

        return to_route('project.admin', [
            'section' => 'activities',
            'participation' => 1,
            'member' => $data['member_id'],
        ])->with('success', 'เพิ่มการเข้าร่วมกิจกรรมเรียบร้อยแล้ว');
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
