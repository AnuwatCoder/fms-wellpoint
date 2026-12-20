<?php

namespace App\Http\Controllers;

use App\Models\HealthActivity;
use App\Models\PointRule;
use App\Models\User;
use App\Services\LeaderboardService;
use App\Services\ProjectAudit;
use App\Services\ProjectSettings;
use App\Services\WalkingSummary;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class MemberPortalController extends Controller
{
    public function health(Request $request): View
    {
        return view('project.health', [
            'summary' => WalkingSummary::forUser($this->member($request)),
            'goals' => $request->routeIs('goals.index'),
            'today' => now(config('wellpoint.display_timezone'))->toImmutable(),
        ]);
    }

    public function goal(Request $request): RedirectResponse
    {
        $data = $request->validate(['goal' => ['required', 'integer', 'min:100', 'max:'.config('wellpoint.evidence.max_steps')]]);
        DB::transaction(function () use ($request, $data): void {
            $user = User::query()->lockForUpdate()->findOrFail($this->member($request)->id);
            $user->update(['daily_step_goal' => $data['goal']]);
            ProjectAudit::record($user, $user, 'walking_goal.updated');
        });

        return back()->with('success', 'บันทึกเป้าหมายการเดินแล้ว');
    }

    public function points(Request $request): View
    {
        $member = $this->member($request);

        return view('project.points', [
            'wallet' => $member->pointWallet,
            'transactions' => $member->pointTransactions()->latest('id')->paginate(),
        ]);
    }

    public function calendar(Request $request): View
    {
        $dates = $request->validate(['day' => 'nullable|date_format:Y-m-d', 'month' => 'nullable|date_format:Y-m']);
        $zone = config('wellpoint.display_timezone');
        $today = CarbonImmutable::today($zone);
        $day = isset($dates['day']) ? CarbonImmutable::parse($dates['day'], $zone) : null;
        $month = ($day ?? (isset($dates['month']) ? CarbonImmutable::parse($dates['month'].'-01', $zone) : $today))->startOfMonth();
        $published = HealthActivity::query()->whereHas('category', fn ($query) => $query->where('is_active', true))->where('status', 'published');
        $range = [$month->utc(), $month->endOfMonth()->utc()];
        $markers = [];
        foreach ((clone $published)->where(fn ($query) => $query->whereBetween('starts_at', $range)->orWhereBetween('ends_at', $range))
            ->select('starts_at', 'ends_at')->cursor() as $activity) {
            foreach (['start' => $activity->starts_at, 'end' => $activity->ends_at] as $kind => $date) {
                if ($date !== null) {
                    $markers[$date->timezone($zone)->toDateString()][$kind] = true;
                }
            }
        }
        $from = $day ?? (isset($dates['month']) ? $month : CarbonImmutable::now($zone));
        $until = $day?->endOfDay() ?? (isset($dates['month']) ? $month->endOfMonth() : null);
        $activities = $published->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', $from->utc()))
            ->when($until, fn ($query) => $query->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', $until?->utc())))
            ->orderByRaw('CASE WHEN starts_at > ? THEN 1 ELSE 0 END', [$from->utc()])
            ->orderByRaw('CASE WHEN starts_at > ? THEN starts_at ELSE ends_at END ASC NULLS LAST', [$from->utc()])
            ->orderBy('id')->paginate()->withQueryString()->fragment('agenda');

        return view('project.calendar', compact('activities', 'today', 'month', 'day', 'markers'));
    }

    public function rules(): View
    {
        $today = now(config('wellpoint.display_timezone'))->toDateString();
        $rules = PointRule::query()->where('rule_type', 'step_tier')->where('is_active', true)
            ->whereDate('effective_from', '<=', $today)->where(fn ($q) => $q->whereNull('effective_until')->orWhereDate('effective_until', '>=', $today))
            ->orderBy('minimum_value')->orderBy('priority')->orderBy('id')->paginate();

        return view('project.rules', ['rules' => $rules, 'project' => ProjectSettings::current()]);
    }

    public function privacy(Request $request): View
    {
        $user = $this->member($request);

        return view('project.privacy', [
            'optIn' => $user->profile->leaderboard_opt_in ?? false,
            'consent' => LeaderboardService::CONSENT,
            'requests' => DB::table('account_deletion_requests')->where('user_id', $user->id)->latest('id')->paginate(),
        ]);
    }

    public function consent(Request $request, LeaderboardService $leaderboard): RedirectResponse
    {
        $request->validate(['opt_in' => 'required|boolean']);
        $leaderboard->updatePrivacy($this->member($request), $request->boolean('opt_in'));

        return back()->with('success', 'บันทึกความยินยอมแล้ว');
    }

    public function deletion(Request $request): RedirectResponse
    {
        $request->validate(['confirm' => 'accepted']);
        DB::transaction(function () use ($request): void {
            $user = User::query()->lockForUpdate()->findOrFail($this->member($request)->id);
            $requests = DB::table('account_deletion_requests');
            if (! (clone $requests)->where('user_id', $user->id)->whereNull('resolved_at')->exists()) {
                $id = $requests->insertGetId(['user_id' => $user->id, 'created_at' => now()]);
                ProjectAudit::record($user, $user, 'privacy.requested', ['request' => $id]);
            }
        });

        return back()->with('success', 'ส่งคำขอให้ผู้ดูแลตรวจสอบแล้ว');
    }
}
