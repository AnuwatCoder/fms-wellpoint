<?php

namespace App\Http\Controllers;

use App\Models\ActivitySubmission;
use App\Models\Badge;
use App\Models\Challenge;
use App\Models\ChallengeParticipant;
use App\Models\ChallengeProgress;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Models\UserBadge;
use App\Services\ActivityService;
use App\Services\ChallengeService;
use App\Services\RewardService;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ParticipationController extends Controller
{
    public function activities(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return view('project.activities', [
            'activities' => ActivityService::openActivities()->with('category')
                ->when($request->integer('focus'), fn ($q, $id) => $q->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$id]))
                ->latest('id')->paginate()->withQueryString(),
            'history' => ActivitySubmission::query()->with('activity')->where('user_id', $user->id)->latest('id')
                ->paginate(pageName: 'history')->withQueryString()->fragment('activity-history'),
            'steps' => (int) $user->stepRecords()->whereDate('activity_date', now(config('wellpoint.display_timezone'))->toDateString())->value('verified_steps'),
        ]);
    }

    public function submit(Request $request, int $activity, ActivityService $service): RedirectResponse
    {
        $request->validate([
            'request_id' => 'required|uuid', 'code' => 'nullable|string|max:100',
            'photo' => ['nullable', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'extensions:jpeg,jpg,png,webp', 'dimensions:max_width=6000,max_height=6000', 'max:'.config('wellpoint.evidence.max_size_kilobytes')],
        ]);
        $file = $request->file('photo');
        $row = $service->submit($request->user(), $activity, $request->input('request_id'), $file instanceof UploadedFile ? $file : null, $request->input('code'));

        return to_route('activities.index')->with('success', match ($row->status) {
            'approved' => 'ผ่านกิจกรรมแล้ว',
            'rejected' => 'รายการนี้ไม่ผ่านการตรวจสอบ',
            default => 'ส่งแล้ว รอผู้ดูแลตรวจสอบ',
        });
    }

    public function file(Request $request, int $submission): StreamedResponse
    {
        $row = ActivitySubmission::query()->findOrFail($submission);
        $user = $request->user();
        abort_unless($user instanceof User && ($row->user_id === $user->id || $user->can('activities.manage')), 403);
        abort_unless($row->evidence_path && Storage::disk('local')->exists($row->evidence_path), 404);

        return Storage::disk('local')->response($row->evidence_path, 'activity-photo', [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function challenges(Request $request): View
    {
        $userId = $request->user()->id;
        $entries = ChallengeParticipant::query()->where('user_id', $userId);
        $challenges = Challenge::query()->where(function ($query) use ($entries): void {
            $query->where(fn ($query) => $query->where('status', 'published')->where('ends_at', '>=', now()))
                ->orWhereIn('id', (clone $entries)->select('challenge_id'));
        })->when($request->integer('focus'), fn ($query, $id) => $query->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$id]))
            ->orderByDesc('starts_at')->orderBy('id')->paginate()->withQueryString();

        $participants = $entries->whereIn('challenge_id', $challenges->pluck('id'))->get()->keyBy('challenge_id');
        $badges = Badge::query()
            ->leftJoin('user_badges', fn (JoinClause $join) => $join
                ->on('user_badges.badge_id', '=', 'badges.id')->where('user_badges.user_id', $userId))
            ->where(fn ($query) => $query->where('badges.is_active', true)->orWhereNotNull('user_badges.id'))
            ->withCasts(['awarded_at' => 'immutable_datetime'])
            ->orderByRaw('CASE WHEN user_badges.id IS NULL THEN 1 ELSE 0 END')
            ->latest('user_badges.awarded_at')->orderBy('badges.id')
            ->paginate(columns: ['badges.*', 'user_badges.awarded_at'], pageName: 'badges')
            ->withQueryString()->fragment('badges');

        return view('project.challenges', [
            'challenges' => $challenges,
            'participants' => $participants,
            'progress' => ChallengeProgress::query()->whereIn('challenge_participant_id', $participants->pluck('id'))->get()->keyBy('challenge_participant_id'),
            'badges' => $badges,
            'earnedCount' => UserBadge::query()->where('user_id', $userId)->whereHas('badge')->count(),
        ]);
    }

    public function join(Request $request, int $challenge, ChallengeService $service): RedirectResponse
    {
        $request->validate(['team' => 'nullable|string|max:60']);
        $service->join($request->user(), $challenge, $request->input('team'));

        return back()->with('success', 'เข้าร่วมภารกิจแล้ว');
    }

    public function refresh(Request $request, ChallengeService $service): RedirectResponse
    {
        $service->refresh($request->user()->id);

        return back()->with('success', 'อัปเดตความคืบหน้าและเหรียญแล้ว');
    }

    public function rewards(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return view('project.rewards', [
            'rewards' => Reward::query()->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('available_from')->orWhere('available_from', '<=', now()))
                ->where(fn ($q) => $q->whereNull('available_until')->orWhere('available_until', '>=', now()))
                ->orderBy('points_cost')->orderBy('id')->paginate()->withQueryString(),
            'redemptions' => RewardRedemption::query()->with('reward')->where('user_id', $user->id)->latest('id')
                ->paginate(pageName: 'history')->withQueryString()->fragment('reward-history'),
            'balance' => (int) $user->pointWallet()->value('available_points'),
        ]);
    }

    public function redeem(Request $request, int $reward, RewardService $service): RedirectResponse
    {
        $request->validate(['request_id' => 'required|uuid', 'points_cost' => 'required|integer|min:1']);
        $service->redeem($request->user(), $reward, $request->input('request_id'), $request->integer('points_cost'));

        return to_route('rewards.index')->with('success', 'แลกรางวัลแล้ว เปิด QR ในประวัติเพื่อรับของ');
    }
}
