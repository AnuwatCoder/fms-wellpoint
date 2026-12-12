<?php

namespace App\Http\Controllers;

use App\Enums\StepEvidenceStatus;
use App\Models\ActivitySubmission;
use App\Models\StepEvidence;
use App\Models\User;
use App\Services\ActivityService;
use App\Services\Ai\AdminAssistant;
use App\Services\ChallengeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class AdminAssistantController extends Controller
{
    public function __construct(private AdminAssistant $assistant) {}

    public function steps(Request $request, StepEvidence $evidence): JsonResponse
    {
        $actor = $this->actor($request);
        abort_if($actor->id === $evidence->user_id, 403);
        abort_unless($evidence->status === StepEvidenceStatus::Pending, 409);

        return response()->json($this->assistant->review($actor, $evidence, $request->boolean('use_ai')));
    }

    public function submission(Request $request, ActivitySubmission $submission): JsonResponse
    {
        $actor = $this->actor($request);
        abort_if($actor->id === $submission->user_id, 403);
        abort_unless($submission->status === 'pending', 409);

        return response()->json($this->assistant->review($actor, $submission, $request->boolean('use_ai')));
    }

    public function activity(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $data = $request->validate([
            'theme' => ['required', 'string', Rule::in(array_keys(AdminAssistant::THEMES))],
            'evidence_type' => ['required', 'string', Rule::in(array_keys(ActivityService::MODES))],
            'frequency' => ['required', 'string', Rule::in(array_keys(ActivityService::FREQUENCIES))],
        ]);

        return response()->json($this->assistant->activity(
            $actor, $data['theme'], $data['evidence_type'], $data['frequency'], $request->boolean('use_ai')
        ));
    }

    public function challenge(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $data = $request->validate([
            'scope_type' => ['required', 'string', Rule::in(array_keys(ChallengeService::SCOPES))],
            'metric' => ['required', 'string', Rule::in(array_keys(ChallengeService::METRICS))],
        ]);

        return response()->json($this->assistant->challenge(
            $actor, $data['scope_type'], $data['metric'], $request->boolean('use_ai')
        ));
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $request->validate(['use_ai' => 'required|boolean']);

        return $actor;
    }
}
