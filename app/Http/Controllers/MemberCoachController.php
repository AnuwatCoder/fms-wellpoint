<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Ai\MemberCoach;
use App\Services\MemberRecommendations;
use App\Services\ProjectAudit;
use App\Services\WalkingSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class MemberCoachController extends Controller
{
    public function index(Request $request, MemberCoach $coach, MemberRecommendations $recommendations): View
    {
        $member = $request->user();
        abort_unless($member instanceof User, 401);
        $summary = WalkingSummary::forUser($member);

        return view('coach.index', [
            'summary' => $summary, 'aiEnabled' => $coach->enabled(),
            'recommendations' => $recommendations->forUser($member, $summary),
        ]);
    }

    public function advice(Request $request, MemberCoach $coach): JsonResponse
    {
        $member = $request->user();
        abort_unless($member instanceof User, 401);
        $request->validate(['consent' => 'required|accepted']);
        $summary = WalkingSummary::forUser($member);
        $advice = $coach->advice($member, $summary);

        return response()->json([
            'source' => $advice === null ? 'local' : ($advice['cached'] ? 'cached' : 'ai'),
            'insight' => $advice['insight'] ?? $summary->insight(),
            'tip' => $advice['tip'] ?? $summary->tip(),
        ]);
    }

    public function goal(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'goal' => 'required|integer|min:1', 'previous' => 'required|integer|min:1',
        ]);
        DB::transaction(function () use ($request, $validated): void {
            $member = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $summary = WalkingSummary::forUser($member);
            if ($summary->goal !== (int) $validated['previous'] || $summary->suggestedGoal !== (int) $validated['goal']) {
                throw ValidationException::withMessages(['goal' => 'ข้อมูลเปลี่ยนไปแล้ว กรุณาตรวจเป้าหมายที่แนะนำอีกครั้ง']);
            }
            if ($member->daily_step_goal !== $summary->suggestedGoal) {
                $member->update(['daily_step_goal' => $summary->suggestedGoal]);
                ProjectAudit::record($member, $member, 'walking_goal.accepted');
            }
        }, 3);

        return to_route('coach.index')->with('success', 'อัปเดตเป้าหมายการเดินรายวันแล้ว');
    }
}
