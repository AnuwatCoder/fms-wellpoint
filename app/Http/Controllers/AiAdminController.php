<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Ai\AiService;
use App\Services\Ai\AiUsage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class AiAdminController extends Controller
{
    public function index(AiService $ai, AiUsage $usage): View
    {
        $summary = $usage->summary();

        return view('admin.ai', [
            'state' => $ai->configuration(),
            'withinBudget' => $summary['requests'] < config('ai.daily_requests')
                && config('ai.daily_tokens') >= $summary['tokens'] + $ai->probeBudget(),
            'summary' => $summary,
            'logs' => DB::table('ai_usage_logs')->latest('id')
                ->paginate(columns: ['feature', 'status', 'duration_ms', 'http_status', 'reported_tokens', 'created_at'])
                ->fragment('usage-history'),
        ]);
    }

    public function test(Request $request, AiService $ai): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $result = $ai->probe($actor);

        return to_route('admin.ai.index')->with('ai_result', [
            'ok' => $result->successful(), 'message' => $result->message(), 'http' => $result->httpStatus,
        ]);
    }
}
